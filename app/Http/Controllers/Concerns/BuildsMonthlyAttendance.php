<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// 1人分の月次勤怠の表を作る処理。一般ユーザーの勤怠一覧（US007）と、管理者のスタッフ別勤怠一覧（US013）で共有する
trait BuildsMonthlyAttendance
{
    /**
     * 1か月分の勤怠一覧の画面に渡す値をまとめて作る
     *
     * @param  User  $user  勤怠を出す人
     * @param  ?string  $date  表示する月（2023-06 の形）。null や形が違うときは今月
     * @return array<string, mixed> 表示する月・前月・翌月・1日1行の表
     */
    private function monthlyAttendance(User $user, ?string $date): array
    {
        $month = $this->targetMonth($date);

        // その月の $user の勤怠。休憩も一緒に読み込み、合計の計算で1行ごとに SQL が走るのを防ぐ（N+1 対策）
        // keyBy('date') で「'2023-06-01' => その日の勤怠」の形にして、日付から探せるようにする
        $records = $user->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->get()
            ->keyBy('date');

        return [
            'date' => $month,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $this->buildRows($month, $records),
        ];
    }

    /**
     * 表示する月を決める。形が違っても 500 にせず、今月にする
     *
     * @param  ?string  $date  2023-06 の形の文字
     * @return Carbon その月の1日
     */
    private function targetMonth(?string $date): Carbon
    {
        if ($date !== null && preg_match('/^\d{4}-\d{2}$/', $date) === 1) {
            return Carbon::createFromFormat('Y-m-d', $date.'-01')->startOfDay();
        }

        return today()->startOfMonth();
    }

    /**
     * 月の1日〜末日を1行ずつ作る。勤怠の無い日は日付だけ入れて、ほかは空にする（FN023-2）
     *
     * @param  Carbon  $month  表示する月の1日
     * @param  Collection<string, AttendanceRecord>  $records  「日付 => その日の勤怠」の並び
     * @return array<int, array<string, mixed>> 1日1行の表
     */
    private function buildRows(Carbon $month, Collection $records): array
    {
        $days = collect(CarbonPeriod::create($month, $month->copy()->endOfMonth()));

        return $days->map(function (Carbon $day) use ($records) {
            // その日の勤怠（無い日は null）
            $record = $records->get($day->toDateString());

            return [
                'id' => $record?->id,
                'date' => $day->isoFormat('MM/DD(ddd)'),
                // 勤怠があれば出勤の時刻は必ずある。無い日に parse(null) を通すと「今の時刻」が出てしまうので、先に分ける
                'clock_in' => $record !== null ? Carbon::parse($record->clock_in)->format('H:i') : '',
                // 出勤中（まだ退勤していない）の日は、勤怠があっても退勤の時刻が null なので、時刻そのものを確かめる
                'clock_out' => $record?->clock_out !== null ? Carbon::parse($record->clock_out)->format('H:i') : '',
                'total_break_time' => $record?->total_break_time,
                'total_time' => $record?->total_time,
            ];
        })->all();
    }
}
