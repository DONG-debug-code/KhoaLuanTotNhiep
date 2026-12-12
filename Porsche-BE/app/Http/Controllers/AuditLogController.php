<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'actor_id' => 'nullable|integer|min:1',
            'action' => 'nullable|string|max:80',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = DB::table('audit_logs as logs')
            ->leftJoin('admins as actors', 'actors.id', '=', 'logs.actor_id')
            ->select(
                'logs.id',
                'logs.actor_id',
                'actors.ho_ten as actor_name',
                'logs.action',
                'logs.target_type',
                'logs.target_id',
                'logs.old_value',
                'logs.new_value',
                'logs.reason',
                'logs.ip',
                'logs.user_agent',
                'logs.created_at'
            )
            ->orderByDesc('logs.created_at')
            ->orderByDesc('logs.id');

        if (!empty($filters['actor_id'])) {
            $query->where('logs.actor_id', $filters['actor_id']);
        }
        if (!empty($filters['action'])) {
            $query->where('logs.action', $filters['action']);
        }
        if (!empty($filters['from'])) {
            $query->whereDate('logs.created_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->whereDate('logs.created_at', '<=', $filters['to']);
        }

        $perPage = (int) ($filters['per_page'] ?? 50);
        $logs = $query->paginate($perPage);

        return response()->json([
            'status' => true,
            'data' => [
                'logs' => $logs->items(),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                ],
            ],
        ]);
    }
}
