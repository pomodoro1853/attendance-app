<?php

namespace App\Http\Controllers;

use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// 申請一覧と申請の詳細（US009。一般ユーザーは自分の申請だけを見る）
class ApplicationController extends Controller
{
    // 申請一覧を表示する（FN031・FN032）。承認待ちと承認済みのタブ分けは、ビューが approval_status の文字で行う
    public function index(Request $request): View
    {
        $user = $request->user();
        // 自分の申請だけを、申請した順（古い順）に取る
        $applications = $user->applications()->orderBy('id')->get();

        $formattedApplications = [];
        foreach ($applications as $application) {
            $formattedApplications[] = [
                'id' => $application->id,
                'approval_status' => $application->approval_status,
                'date' => $application->new_date->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => $application->application_date,
            ];
        }

        return view('user.user-application-list', [
            'user' => $user,
            'formattedApplications' => $formattedApplications,
        ]);
    }

    // 申請の詳細を表示する（FN033）。勤怠詳細のビューの「閲覧だけ」の表示に、申請した内容を渡す
    public function show(Request $request, int $id): View
    {
        $application = Application::with('proposalBreaks')->findOrFail($id);
        abort_if($application->user_id !== $request->user()->id, 403);

        return view('user.user-detail', [
            'user' => $request->user(),
            // 値は勤怠ではなく申請から取る。形は勤怠詳細（AttendanceRecordController@show）とそろえる
            'data' => [
                // ビューの form の送り先が /attendance/{id} なので、申請ではなく勤怠の番号を入れる
                'id' => $application->attendance_record_id,
                // null でないので、ビューは「閲覧だけ」の表示になる
                'application' => $application,
                // new_date は $casts で日付にしてあるので、そのまま format() が使える
                'year' => $application->new_date->format('Y年'),
                'date' => $application->new_date->format('n月j日'),
                // 時刻の列は $casts が無く文字なので、Carbon に変えてから H:i にする
                'clock_in' => Carbon::parse($application->new_clock_in)->format('H:i'),
                // 退勤前の申請は退勤が null
                'clock_out' => $application->new_clock_out !== null ? Carbon::parse($application->new_clock_out)->format('H:i') : '',
                'breaks' => $this->formatProposalBreaks($application),
                'comment' => $application->comment,
            ],
        ]);
    }

    // 申請した休憩を、ビューの形（H:i の文字）にそろえる。閲覧だけなので、勤怠詳細のような空の1行は足さない
    private function formatProposalBreaks(Application $application): array
    {
        $breaks = [];
        foreach ($application->proposalBreaks as $break) {
            // 休憩中のまま申請したときは、終わりが null
            $breaks[] = [
                'break_in' => Carbon::parse($break->break_in)->format('H:i'),
                'break_out' => $break->break_out !== null ? Carbon::parse($break->break_out)->format('H:i') : '',
            ];
        }

        return $breaks;
    }
}
