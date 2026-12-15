<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// 修正申請の承認画面と承認（US015。管理者だけ）
class ApplicationController extends Controller
{
    /**
     * 選んだ申請の中身を、承認画面に出す（FN050）。無い番号は 404
     *
     * @param  int  $id  申請の番号
     * @return View 修正申請承認画面
     */
    public function show(int $id): View
    {
        // ビューが申請した人の名前と休憩を使うので、一緒に読む。無い番号なら 404
        $application = Application::with(['user', 'proposalBreaks'])->findOrFail($id);

        return view('admin.admin-application-detail', [
            'application' => $application,
            'user' => $application->user,
        ]);
    }

    /**
     * 申請を承認する（FN051）。申請の内容で勤怠を書き換え、申請を承認済みにする
     *
     * @param  int  $id  申請の番号
     * @return RedirectResponse 承認画面へ戻る。ボタンの代わりに「承認済み」が出る
     */
    public function approve(int $id): RedirectResponse
    {
        $application = Application::with(['attendanceRecord', 'proposalBreaks'])->findOrFail($id);

        // 承認済みなら何もしない。もう一度反映すると、承認の後に直した勤怠が申請の内容に戻ってしまう
        // approval_status はアクセサで「承認済み」などの文字に変わるので、DB に入っている数字のまま比べる
        if ($application->getRawOriginal('approval_status') === Application::STATUS_APPROVED) {
            return redirect('/stamp_correction_request/approve/'.$id);
        }

        $record = $application->attendanceRecord;

        // 勤怠・休憩・申請の状態は、全部そろって変える。途中で失敗したら、どれも元のまま
        DB::transaction(function () use ($application, $record) {
            $record->update([
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out,
                'comment' => $application->comment,
            ]);

            // 今の休憩は全部消し、申請の休憩で作り直す（数が違っても、そのまま置き換わる）
            $record->breaks()->delete();

            // 申請の休憩の列名は break_in・break_out（new_ が付くのは申請そのものの列だけ）
            foreach ($application->proposalBreaks as $break) {
                $record->breaks()->create([
                    'break_in' => $break->break_in,
                    'break_out' => $break->break_out,
                ]);
            }

            $application->update([
                'approval_status' => Application::STATUS_APPROVED,
            ]);
        });

        // 同じ画面に戻ると、ボタンの代わりに「承認済み」が出る
        return redirect('/stamp_correction_request/approve/'.$id);
    }
}
