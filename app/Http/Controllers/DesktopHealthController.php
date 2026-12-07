<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class DesktopHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        abort_unless(config('desktop.enabled'), 404);

        try {
            $applied = DB::table('migrations')->pluck('migration')->all();
            $required = array_map(fn (string $file) => basename($file, '.php'), glob(database_path('migrations/*.php')) ?: []);
            if (array_diff($required, $applied)) {
                return response()->json([
                    'application' => 'cure-compliance',
                    'protocol' => config('desktop.protocol'),
                    'status' => 'unavailable',
                ], 503)->header('Cache-Control', 'no-store');
            }

            return response()->json([
                'application' => 'cure-compliance',
                'protocol' => config('desktop.protocol'),
                'status' => 'ready',
            ])->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'application' => 'cure-compliance',
                'protocol' => config('desktop.protocol'),
                'status' => 'unavailable',
            ], 503)->header('Cache-Control', 'no-store');
        }
    }
}
