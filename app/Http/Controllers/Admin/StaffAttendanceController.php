<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\BuildsMonthlyAttendance;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

// スタッフ別の月次勤怠一覧と、その CSV 出力（管理者。US013）
class StaffAttendanceController extends Controller
{
    use BuildsMonthlyAttendance;

    // 選んだスタッフの、表示する月の勤怠を出す（FN043・FN044）。無い id は 404
    public function index(Request $request, int $id): View
    {
        $user = User::findOrFail($id);

        return view('admin.staff-attendance-list', $this->monthlyAttendance($user, $request->query('date')) + ['user' => $user]);
    }

    // 「CSV出力」を受ける（FN045）。選んだスタッフの、画面で開いていた月の勤怠を、画面の一覧と同じ列でダウンロードさせる
    public function export(Request $request): StreamedResponse
    {
        // フォームの隠し欄（user_id・year_month）から、誰のどの月かを受け取る。無い id は 404
        $user = User::findOrFail($request->input('user_id'));
        // 画面と同じ表を作る処理を使う（打刻の無い日も、日付だけの行になる）
        $attendance = $this->monthlyAttendance($user, $request->input('year_month'));
        $rows = $attendance['formattedAttendanceRecords'];
        $fileName = 'attendance_'.$user->id.'_'.$attendance['date']->format('Y-m').'.csv';

        // 中身を書く関数を渡すと、ダウンロードのときに呼ばれ、書いたものがそのままファイルの中身になる
        return response()->streamDownload(function () use ($rows) {
            // php://output は「返事の本文」へ書く先
            $stream = fopen('php://output', 'w');
            // Excel で開いても文字化けしないよう、先頭に BOM（UTF-8 の印）を付ける
            fwrite($stream, "\u{FEFF}");
            fputcsv($stream, ['日付', '出勤', '退勤', '休憩', '合計']);

            // 1日分ずつ、その場で1行書く（fputcsv は1回で1行。並べるのは文字だけ）
            foreach ($rows as $row) {
                fputcsv($stream, [
                    $row['date'],
                    $row['clock_in'],
                    $row['clock_out'],
                    // 休憩と合計は、画面と同じく 1:00 の形。打刻の無い日は空
                    ! empty($row['total_break_time']) ? Carbon::parse($row['total_break_time'])->format('G:i') : '',
                    ! empty($row['total_time']) ? Carbon::parse($row['total_time'])->format('G:i') : '',
                ]);
            }

            fclose($stream);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
