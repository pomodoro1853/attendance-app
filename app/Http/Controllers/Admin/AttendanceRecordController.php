<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// 管理者の勤怠一覧（US010。その日の全員の勤怠）
class AttendanceRecordController extends Controller
{
    /**
     * 選んだ日の、全員の勤怠一覧を表示する（FN034・FN035）
     *
     * @param  Request  $request  date に表示する日（2023-06-01 の形）が入る。無ければ今日
     * @return View 管理者の勤怠一覧画面
     */
    public function index(Request $request): View
    {
        $date = $this->targetDay($request->query('date'));

        return view('admin.admin-attendance-list', [
            'date' => $date,
            'previousDay' => $date->copy()->subDay()->toDateString(),
            'nextDay' => $date->copy()->addDay()->toDateString(),
            // 一般ユーザー全員。ビューはこの順に1人ずつ回し、その日の勤怠がある人だけ行を出す
            'users' => User::where('admin_status', false)->orderBy('id')->get(),
            // その日の全員の勤怠。休憩も一緒に読み込み、合計の計算で1行ごとに SQL が走るのを防ぐ（N+1 対策）
            'attendanceRecords' => AttendanceRecord::with('breaks')->where('date', $date->toDateString())->get(),
        ]);
    }

    /**
     * 表示する日を決める。形が違っても 500 にせず、今日にする
     *
     * @param  ?string  $date  2023-06-01 の形の文字
     * @return Carbon 表示する日
     */
    private function targetDay(?string $date): Carbon
    {
        if ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            return Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        }

        return today();
    }
}
