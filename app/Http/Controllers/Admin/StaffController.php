<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;

// スタッフ一覧（管理者。US012）
class StaffController extends Controller
{
    /**
     * 一般ユーザー全員の氏名とメールアドレスを出す（FN041）
     *
     * @return View スタッフ一覧画面
     */
    public function index(): View
    {
        $users = User::where('admin_status', false)->orderBy('id')->get();

        return view('admin.staff-list', ['users' => $users]);
    }
}
