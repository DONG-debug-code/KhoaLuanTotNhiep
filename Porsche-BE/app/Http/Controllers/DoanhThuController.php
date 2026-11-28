<?php

namespace App\Http\Controllers;

use App\Services\DoanhThuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DoanhThuController extends Controller
{
    public function tongQuan(Request $request, DoanhThuService $service): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $service->tongQuan(DoanhThuService::kyHopLe($request->query('ngay'))),
        ]);
    }

    public function xuat(Request $request, DoanhThuService $service): StreamedResponse
    {
        $ngay = DoanhThuService::kyHopLe($request->query('ngay'));
        $rows = $service->xuatCsv($ngay);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "bao-cao-doanh-thu-{$ngay}-ngay.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
