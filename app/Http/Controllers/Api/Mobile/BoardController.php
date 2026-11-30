<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Support\SysadminBoard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The sysadmin's two boards in the app (screens board_bd and board_ops): same numbers as the web dashboard, cached 5 minutes. */
class BoardController extends Controller
{
    public function bd(Request $request)
    {
        abort_unless($request->user()->hasRole('sysadmin'), 403);
        $request->boolean('refresh') && Cache::forget('sysadmin_board_bd');

        return response()->json(Cache::remember('sysadmin_board_bd', 300, fn () => SysadminBoard::bd()));
    }

    public function ops(Request $request)
    {
        abort_unless($request->user()->hasRole('sysadmin'), 403);
        $request->boolean('refresh') && Cache::forget('sysadmin_board_ops');
        $ops = Cache::remember('sysadmin_board_ops', 300, fn () => SysadminBoard::ops());
        $ops['alerts'] = array_map(fn ($a) => array_diff_key($a, ['url' => 1]), $ops['alerts']);   // web links are not for the app

        return response()->json($ops);
    }
}
