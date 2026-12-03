<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// 勤怠一覧画面（US007）と勤怠詳細画面（一般 US008・管理者 US011。同じ URL を権限で出し分ける）
class AttendanceRecordController extends Controller
{
    // 勤怠詳細を出す（FN026・FN037）。無い id は 404。一般ユーザーが他の人の勤怠を開くと 403
    public function show(Request $request, int $id): View
    {
        $record = AttendanceRecord::with('breaks')->findOrFail($id);

        // 管理者は、誰の勤怠でも開ける。名前の欄には、ログイン中の管理者ではなく勤怠の持ち主を出す
        if ($request->user()->admin_status) {
            return view('admin.admin-detail', [
                'user' => $record->user,
                'attendanceRecord' => $this->detailData($record),
            ]);
        }

        abort_if($record->user_id !== $request->user()->id, 403);

        return view('user.user-detail', [
            'user' => $request->user(),
            // 承認待ちの申請があれば、ビューは閲覧だけの表示に切り替わる（FN027）
            'data' => $this->detailData($record) + [
                'application' => $record->applications()->where('approval_status', Application::STATUS_PENDING)->first(),
            ],
        ]);
    }

    // 詳細画面の入力欄に入れる値。一般と管理者のビューで同じ形を使う
    private function detailData(AttendanceRecord $record): array
    {
        $date = Carbon::parse($record->date);

        return [
            'id' => $record->id,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => Carbon::parse($record->clock_in)->format('H:i'),
            // 出勤中の日は退勤の時刻がまだ無い（一覧の buildRows と同じ守り）
            'clock_out' => $record->clock_out !== null ? Carbon::parse($record->clock_out)->format('H:i') : '',
            'breaks' => $this->formatBreaks($record),
            'comment' => $record->comment,
        ];
    }

    // 「修正」を受ける。一般ユーザーは修正申請を作り（FN030）、管理者は勤怠を直接直す（FN040）。
    // 入力チェックは AttendanceCorrectionRequest が先に済ませている
    public function update(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        $record = AttendanceRecord::findOrFail($id);

        if ($request->user()->admin_status) {
            $this->updateDirectly($request, $record);

            return redirect('/attendance/' . $id);
        }

        abort_if($record->user_id !== $request->user()->id, 403);

        // 申請と申請の休憩は、両方そろって保存する。途中で失敗したら、どちらも保存しない
        DB::transaction(function () use ($request, $record) {
            $application = new Application([
                'new_date' => $record->date,
                'new_clock_in' => $request->input('new_clock_in'),
                'new_clock_out' => $request->input('new_clock_out'),
                'comment' => $request->input('comment'),
                'approval_status' => Application::STATUS_PENDING,
            ]);
            // user_id・attendance_record_id は $fillable に入れていないので、直接入れる（clockIn と同じ）
            $application->user_id = $record->user_id;
            $application->attendance_record_id = $record->id;
            $application->save();

            foreach ($request->input('new_break_in', []) as $index => $breakIn) {
                // 末尾の空の休憩欄（何も入れていない行）は保存しない
                if ($breakIn === null) {
                    continue;
                }
                $application->proposalBreaks()->create([
                    'break_in' => $breakIn,
                    'break_out' => $request->input("new_break_out.$index"),
                ]);
            }
        });

        return redirect('/attendance/' . $id);
    }

    // 管理者の直接修正（FN040）。勤怠の時刻・備考を書き換え、休憩は入力された内容に置き換える
    private function updateDirectly(AttendanceCorrectionRequest $request, AttendanceRecord $record): void
    {
        // 勤怠と休憩は、両方そろって直す。途中で失敗したら、どちらも元のまま
        DB::transaction(function () use ($request, $record) {
            // 持ち主（user_id）と日付は変えない。直すのは画面で入力できる3つの欄だけ
            $record->update([
                'clock_in' => $request->input('new_clock_in'),
                'clock_out' => $request->input('new_clock_out'),
                'comment' => $request->input('comment'),
            ]);

            // 今の休憩を消してから作り直す（何件を直し、何件を足したかを比べなくて済む）
            $record->breaks()->delete();

            foreach ($request->input('new_break_in', []) as $index => $breakIn) {
                // 末尾の空の休憩欄（何も入れていない行）は保存しない
                if ($breakIn === null) {
                    continue;
                }
                $record->breaks()->create([
                    'break_in' => $breakIn,
                    'break_out' => $request->input("new_break_out.$index"),
                ]);
            }
        });
    }

    // 休憩を、ビューの入力欄に入れる形（['break_in' => '12:00', 'break_out' => '13:00'] の並び）にする
    private function formatBreaks(AttendanceRecord $record): array
    {
        $breaks = [];
        foreach ($record->breaks as $break) {
            // 始まりは休憩入のボタンで必ず入る。終わりは休憩中だと null なので、parse(null)（今の時刻）を通さない
            $breaks[] = [
                'break_in' => Carbon::parse($break->break_in)->format('H:i'),
                'break_out' => $break->break_out !== null ? Carbon::parse($break->break_out)->format('H:i') : '',
            ];
        }

        return $breaks;
    }

    // 表示する月の自分の勤怠を、1日1行で出す（FN023・FN024）
    public function index(Request $request): View
    {
        $month = $this->targetMonth($request->query('date'));

        // その月の自分の勤怠。休憩も一緒に読み込み、合計の計算で1行ごとに SQL が走るのを防ぐ（N+1 対策）
        // keyBy('date') で「'2023-06-01' => その日の勤怠」の形にして、日付から探せるようにする
        $records = $request->user()->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->get()
            ->keyBy('date');

        return view('user.user-attendance-list', [
            'date' => $month,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $this->buildRows($month, $records),
        ]);
    }

    // ?date=2023-06 の形なら、その月の1日。無い・形が違うときは今月の1日（形が違っても 500 にしないため）
    private function targetMonth(?string $date): Carbon
    {
        if ($date !== null && preg_match('/^\d{4}-\d{2}$/', $date) === 1) {
            return Carbon::createFromFormat('Y-m-d', $date . '-01')->startOfDay();
        }

        return today()->startOfMonth();
    }

    // 月の1日〜末日を1行ずつ作る。勤怠の無い日は日付だけ入れて、ほかは空にする（FN023-2）
    private function buildRows(Carbon $month, Collection $records): array
    {
        $rows = [];
        foreach (CarbonPeriod::create($month, $month->copy()->endOfMonth()) as $day) {
            // その日の勤怠（無い日は null）
            $record = $records->get($day->toDateString());
            $rows[] = [
                'id' => $record?->id,
                'date' => $day->isoFormat('MM/DD(ddd)'),
                // 勤怠があれば出勤の時刻は必ずある。無い日に parse(null) を通すと「今の時刻」が出てしまうので、先に分ける
                'clock_in' => $record !== null ? Carbon::parse($record->clock_in)->format('H:i') : '',
                // 出勤中（まだ退勤していない）の日は、勤怠があっても退勤の時刻が null なので、時刻そのものを確かめる
                'clock_out' => $record?->clock_out !== null ? Carbon::parse($record->clock_out)->format('H:i') : '',
                'total_break_time' => $record?->total_break_time,
                'total_time' => $record?->total_time,
            ];
        }

        return $rows;
    }
}
