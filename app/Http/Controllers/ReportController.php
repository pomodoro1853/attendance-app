<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

// マイ勤怠レポート（一般ユーザー。US016）。今月を含む過去6か月の勤怠から集計する
class ReportController extends Controller
{
    // 1日の所定の労働時間（秒）。これを超えた分が残業（FN053）
    private const REGULAR_WORK_SECONDS = 8 * 60 * 60;

    // 始業の時刻。これより後の出勤は遅刻（FN056）
    private const WORK_START_TIME = '09:00:00';

    // 終業の時刻。これより前の退勤は早退（FN056）
    private const WORK_END_TIME = '18:00:00';

    // 長時間労働とみなす1日の労働時間（秒）。これを超えたら数える（FN056）
    private const LONG_WORK_SECONDS = 10 * 60 * 60;

    /**
     * マイ勤怠レポート画面を表示する（FN052〜FN056）
     *
     * @param  Request  $request  ログイン中のユーザーを取り出すために使う
     * @return View 基本サマリー・月次推移・今月の異常検知を渡したレポート画面
     */
    public function index(Request $request): View
    {
        // 今月を最後にした6か月分の月初（古い順）。月末が31日の月でもずれないよう NoOverflow を使う
        $months = collect(range(5, 0))
            ->map(fn (int $monthsAgo) => today()->startOfMonth()->subMonthsNoOverflow($monthsAgo));

        // 6か月分の勤怠のうち、退勤まで終わった日だけを集計に使う。休憩も一緒に読む（N+1 対策）
        $records = $request->user()->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$months->first()->toDateString(), today()->endOfMonth()->toDateString()])
            ->whereNotNull('clock_out')
            ->get();

        // 今月の勤怠（異常検知に使う）
        $thisMonth = $records->filter(fn (AttendanceRecord $record) => $record->date >= $months->last()->toDateString());

        // 今月の遅刻・早退・長時間労働の回数（FN056）。時刻は同じ形の文字なので、そのまま大小を比べられる（秒まで比べる）
        $anomalies = [
            'late_count' => $thisMonth->filter(fn (AttendanceRecord $record) => $record->clock_in > self::WORK_START_TIME)->count(),
            'early_leave_count' => $thisMonth->filter(fn (AttendanceRecord $record) => $record->clock_out < self::WORK_END_TIME)->count(),
            'long_work_count' => $thisMonth->filter(fn (AttendanceRecord $record) => $record->workSeconds() > self::LONG_WORK_SECONDS)->count(),
        ];

        return view('reports.index', [
            'summary' => $this->summary($records),
            'monthlyTrend' => $this->monthlyTrend($months, $records),
            'anomalies' => $anomalies,
        ]);
    }

    /**
     * 6か月の総労働時間・総残業時間と、1日あたりの平均労働時間（FN053）
     *
     * @param  Collection<int, AttendanceRecord>  $records  退勤まで終わった勤怠
     * @return array{total_work_minutes: int, total_overtime_minutes: int, avg_work_minutes: int} どれも分
     */
    private function summary(Collection $records): array
    {
        $workSeconds = $this->workSeconds($records);

        return [
            'total_work_minutes' => intdiv($workSeconds, 60),
            'total_overtime_minutes' => intdiv($this->overtimeSeconds($records), 60),
            // 勤怠の無いユーザーでも 0 で割らないよう、日数が 0 なら 0
            'avg_work_minutes' => $records->isEmpty() ? 0 : intdiv(intdiv($workSeconds, $records->count()), 60),
        ];
    }

    /**
     * 月ごとの労働時間と残業時間。データの無い月は 0（FN054）
     *
     * @param  Collection<int, Carbon>  $months  6か月分の月初（古い順）
     * @param  Collection<int, AttendanceRecord>  $records  退勤まで終わった勤怠
     * @return array<int, array{month: string, work_minutes: int, overtime_minutes: int}>
     */
    private function monthlyTrend(Collection $months, Collection $records): array
    {
        // 「'2023-06' => その月の勤怠」の形に分ける（date は '2023-06-01' の文字なので、先頭7文字が年-月）
        $recordsByMonth = $records->groupBy(fn (AttendanceRecord $record) => substr($record->date, 0, 7));

        return $months->map(function (Carbon $month) use ($recordsByMonth) {
            // 勤怠の無い月は、空の並びにして 0 を出す
            $monthRecords = $recordsByMonth->get($month->format('Y-m'), collect());

            return [
                'month' => $month->format('Y/m'),
                'work_minutes' => intdiv($this->workSeconds($monthRecords), 60),
                'overtime_minutes' => intdiv($this->overtimeSeconds($monthRecords), 60),
            ];
        })->all();
    }

    /**
     * 労働時間の合計（秒）
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    private function workSeconds(Collection $records): int
    {
        return $records->sum(fn (AttendanceRecord $record) => $record->workSeconds());
    }

    /**
     * 残業時間の合計（秒）。1日ごとに、所定の8時間を超えた分だけを足す
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    private function overtimeSeconds(Collection $records): int
    {
        return $records->sum(fn (AttendanceRecord $record) => max(0, $record->workSeconds() - self::REGULAR_WORK_SECONDS));
    }
}
