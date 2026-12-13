<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BuildsMonthlyAttendance;
use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// 勤怠一覧画面（US007）と勤怠詳細画面（一般 US008・管理者 US011。同じ URL を権限で出し分ける）
class AttendanceRecordController extends Controller
{
    use BuildsMonthlyAttendance;

    /**
     * 勤怠詳細を表示する（FN026・FN037）。無い番号は 404、一般ユーザーが他の人の勤怠を開くと 403
     *
     * @param  Request  $request  ログイン中のユーザーを取り出すために使う
     * @param  int  $id  勤怠の番号
     * @return View 一般ユーザー用か管理者用の勤怠詳細画面
     */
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

    /**
     * 詳細画面の入力欄に入れる値を作る。一般ユーザーと管理者のビューで同じ形を使う
     *
     * @param  AttendanceRecord  $record  表示する勤怠
     * @return array<string, mixed> 年・日付・出勤・退勤・休憩・備考
     */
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

    /**
     * 「修正」を受ける。一般ユーザーは修正申請を作り（FN030）、管理者は勤怠を直接直す（FN040）
     *
     * @param  AttendanceCorrectionRequest  $request  入力チェック済みの、修正したい内容
     * @param  int  $id  勤怠の番号
     * @return RedirectResponse 勤怠詳細画面へ戻る
     */
    public function update(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        $record = AttendanceRecord::findOrFail($id);

        if ($request->user()->admin_status) {
            $this->updateDirectly($request, $record);

            return redirect('/attendance/'.$id);
        }

        abort_if($record->user_id !== $request->user()->id, 403);

        // 承認待ちの申請があるときは、画面を通さず直接送られても、2件目の申請を作らない（FN027）
        if ($record->applications()->where('approval_status', Application::STATUS_PENDING)->exists()) {
            return redirect('/attendance/'.$id);
        }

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

        return redirect('/attendance/'.$id);
    }

    /**
     * 管理者の直接修正（FN040）。勤怠の時刻・備考を書き換え、休憩は入力された内容に置き換える
     *
     * @param  AttendanceCorrectionRequest  $request  入力チェック済みの、修正したい内容
     * @param  AttendanceRecord  $record  直す勤怠
     */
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

    /**
     * 休憩を、ビューの入力欄に入れる形にそろえる
     *
     * @param  AttendanceRecord  $record  休憩を取り出す勤怠
     * @return array<int, array{break_in: string, break_out: string}> H:i の文字。休憩中の休憩の終わりは空
     */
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

    /**
     * 表示する月の自分の勤怠を、1日1行で出す（FN023・FN024）
     *
     * @param  Request  $request  date に表示する月（2023-06 の形）が入る。無ければ今月
     * @return View 一般ユーザーの勤怠一覧画面
     */
    public function index(Request $request): View
    {
        return view('user.user-attendance-list', $this->monthlyAttendance($request->user(), $request->query('date')));
    }
}
