<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\BuildsMonthlyAttendance;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

// スタッフ別の月次勤怠一覧（管理者。US013）
class StaffAttendanceController extends Controller
{
    use BuildsMonthlyAttendance;

    // 選んだスタッフの、表示する月の勤怠を出す（FN043・FN044）。無い id は 404
    public function index(Request $request, int $id): View
    {
        $user = User::findOrFail($id);

        return view('admin.staff-attendance-list', $this->monthlyAttendance($user, $request->query('date')) + ['user' => $user]);
    }
}
