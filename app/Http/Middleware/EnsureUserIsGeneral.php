<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// 一般ユーザーだけを通す（画面の隔離。管理者が一般ユーザーの画面を開いたら 403）
class EnsureUserIsGeneral
{
    // EnsureUserIsAdmin と対になる門番。条件だけが逆になる
    public function handle(Request $request, Closure $next): Response
    {
        // ちょうど false のときだけ通す（判断できない値は、止める側に倒す）
        abort_if($request->user()->admin_status !== false, 403);

        return $next($request);
    }
}
