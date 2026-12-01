<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// 管理者だけを通す（画面の隔離。一般ユーザーが管理者の画面を開いたら 403）
class EnsureUserIsAdmin
{
    // ルートのコントローラーより先に動く。$next($request) を呼ぶと「次へ進む（コントローラーへ）」
    public function handle(Request $request, Closure $next): Response
    {
        // ちょうど true のときだけ通す（判断できない値は、止める側に倒す）
        abort_if($request->user()->admin_status !== true, 403);

        return $next($request);
    }
}
