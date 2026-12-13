<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * 例外の扱いを登録する（公開API のエラーレスポンスの統一）
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // 公開API で、無い番号の勤怠を開いたときの 404（ID17-3）。
        // ModelNotFoundException は、ここに届く前に NotFoundHttpException に包み直される。元の例外は getPrevious() で取り出せる
        $this->renderable(function (NotFoundHttpException $e, Request $request): ?JsonResponse {
            if ($e->getPrevious() instanceof ModelNotFoundException && $request->is('api/*')) {
                return response()->json(['error' => '勤怠情報が見つかりませんでした。'], 404);
            }

            // null を返すと、Laravel の普段の 404 の画面になる
            return null;
        });

        // 公開API で、本人でも管理者でもない人が勤怠を更新・削除しようとしたときの 403（FN067・FN068）。
        // 404 と同じく、AuthorizationException は AccessDeniedHttpException に包み直されて届く
        $this->renderable(function (AccessDeniedHttpException $e, Request $request): ?JsonResponse {
            if ($request->is('api/*') && $e->getPrevious() instanceof AuthorizationException) {
                return response()->json(['error' => 'この操作を実行する権限がありません。'], 403);
            }

            return null;
        });
    }

    /**
     * 例外を JSON で返すかどうかを決める。公開API は Accept ヘッダが無くても JSON で返す（FN058・FN066）
     *
     * @param  Request  $request
     */
    protected function shouldReturnJson($request, Throwable $e): bool
    {
        if ($request->is('api/*')) {
            return true;
        }

        return parent::shouldReturnJson($request, $e);
    }
}
