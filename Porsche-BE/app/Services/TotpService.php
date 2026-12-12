<?php

namespace App\Services;

use App\Support\Permissions;

class TotpService
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const STEP_SECONDS = 30;

    public function requiredForRole(?string $roleCode): bool
    {
        if (!config('admin.two_factor_required', true)) {
            return false;
        }

        if ($roleCode === 'super_admin') {
            return true;
        }

        foreach (['view', 'view_team', 'view_own', 'view_branch'] as $ability) {
            if (Permissions::allows($roleCode, 'invoices', $ability)
                || Permissions::allows($roleCode, 'customers', $ability)) {
                return true;
            }
        }

        return false;
    }

    public function generateSecret(): string
    {
        return $this->encodeBase32(random_bytes(20));
    }

    public function provisioningUri(string $email, string $secret): string
    {
        $issuer = 'Porsche Showroom';
        $label = rawurlencode($issuer . ':' . $email);

        return 'otpauth://totp/' . $label . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=' . self::STEP_SECONDS;
    }

    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timestamp ??= time();
        foreach ([-1, 0, 1] as $window) {
            if (hash_equals($this->codeAt($secret, $timestamp + ($window * self::STEP_SECONDS)), $code)) {
                return true;
            }
        }

        return false;
    }

    private function codeAt(string $secret, int $timestamp): string
    {
        $counter = intdiv($timestamp, self::STEP_SECONDS);
        $counterBytes = pack('N2', intdiv($counter, 0x100000000), $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counterBytes, $this->decodeBase32($secret), true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function encodeBase32(string $value): string
    {
        $bits = '';
        foreach (str_split($value) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $encoded .= self::BASE32[bindec($chunk)];
            }
        }

        return $encoded;
    }

    private function decodeBase32(string $value): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($value, '='))) as $character) {
            $position = strpos(self::BASE32, $character);
            if ($position === false) {
                throw new \InvalidArgumentException('Mã bí mật TOTP không hợp lệ.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }
}
