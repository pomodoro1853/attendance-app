<?php

use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\AttendanceRecordController as AdminAttendanceRecordController;
use App\Http\Controllers\Admin\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\StaffAttendanceController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRecordController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Fortify が作るルート（/register・/login・/logout など）は、ここには書かない。
|
*/

// ロゴのリンク先「/」。ログインの状態と権限で行き先を分ける
Route::get('/', function () {
    if (! Auth::check()) {
        return redirect('/login');
    }

    return redirect(Auth::user()->admin_status ? '/admin/attendance/list' : '/attendance');
});

// 管理者のログイン・ログアウト（US004・US005）。Fortify は /admin の道を作らないので手で足す。
// 処理は一般ユーザーと同じ Fortify のコントローラー。管理者かどうかは authenticateUsing が URL で見分ける
Route::get('/admin/login', [AdminLoginController::class, 'create'])->middleware('guest');
Route::post('/admin/login', [AuthenticatedSessionController::class, 'store'])->middleware(['guest', 'throttle:login']);
Route::post('/admin/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth');

// 管理者の画面。一般ユーザーが開くと 403（画面の隔離）
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/attendance/list', [AdminAttendanceRecordController::class, 'index']);
    Route::get('/staff/list', [StaffController::class, 'index']);
    Route::get('/attendance/staff/{id}', [StaffAttendanceController::class, 'index'])->whereNumber('id');
});
// 修正申請の承認画面（US015）と CSV 出力（FN045）。URL が /admin で始まらないので、上のまとまりの外で管理者だけに絞る
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/stamp_correction_request/approve/{id}', [AdminApplicationController::class, 'show'])->whereNumber('id');
    Route::post('/stamp_correction_request/approve/{id}', [AdminApplicationController::class, 'approve'])->whereNumber('id');
    // スタッフ別勤怠一覧の「CSV出力」。送り先は、画面のフォームに合わせて /export
    Route::post('/export', [StaffAttendanceController::class, 'export']);
});

// 一般ユーザーだけの画面。管理者が開くと 403（画面の隔離）。メールの確認が済んでいない人は、メール認証誘導画面へ送られる（FN011）
Route::middleware(['auth', 'verified', 'general'])->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'index']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::get('/attendance/list', [AttendanceRecordController::class, 'index']);
    // マイ勤怠レポート（US016）。ヘッダーの「レポート」の行き先
    Route::get('/attendance/report', [ReportController::class, 'index']);
    // 申請一覧の「詳細」の行き先。申請した内容を閲覧だけで見せる
    Route::get('/application/{id}', [ApplicationController::class, 'show'])->whereNumber('id');
});

// 一般ユーザーと管理者で共有する画面（同じ URL で、権限によって中身を出し分ける）
Route::middleware(['auth', 'verified'])->group(function () {
    // {id} は数字だけにする。/attendance/list などが {id} に吸い込まれないようにするため
    Route::get('/attendance/{id}', [AttendanceRecordController::class, 'show'])->whereNumber('id');
    Route::post('/attendance/{id}', [AttendanceRecordController::class, 'update'])->whereNumber('id');
    // 申請一覧（一般ユーザーは自分の申請、管理者は全員の申請）
    Route::get('/stamp_correction_request/list', [ApplicationController::class, 'index']);
});
