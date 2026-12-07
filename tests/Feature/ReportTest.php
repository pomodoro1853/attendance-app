<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// US016 マイ勤怠レポート（一般ユーザー。FN052〜FN056。テストケース一覧 ID20）
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-15 10:00:00');
        $this->user = User::factory()->create();
    }

    // $user の勤怠を1日作る。休憩は 12:00〜13:00 の1時間を付ける（$clockOut が null なら退勤前）
    private function work(string $date, string $clockIn, ?string $clockOut, ?User $user = null): void
    {
        $record = AttendanceRecord::factory()->for($user ?? $this->user)
            ->create(['date' => $date, 'clock_in' => $clockIn, 'clock_out' => $clockOut]);
        AttendanceBreak::factory()->for($record, 'attendanceRecord')->create();
    }

    // 未ログインで開くと、ログイン画面へ送られる（ID20-1・FN052）
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/attendance/report')->assertRedirect('/login');
    }

    // 勤怠から、サマリー・月次推移・今月の異常検知が正しく計算される（ID20-2・FN053・FN054・FN056）
    public function test_statistics_are_calculated_from_records(): void
    {
        $this->work('2022-12-28', '09:00:00', '18:00:00');  // 6か月より前なので入らない
        $this->work('2023-02-01', '09:00:00', '18:00:00');  // 8時間
        $this->work('2023-05-10', '09:45:00', '18:00:00');  // 7時間15分（先月の遅刻は、今月の回数に入らない）
        $this->work('2023-06-01', '08:00:00', '21:00:00');  // 12時間（残業4時間・長時間労働）
        $this->work('2023-06-02', '09:30:00', '18:00:00');  // 7時間30分（遅刻）
        $this->work('2023-06-05', '09:00:00', '17:00:00');  // 7時間（早退）
        $this->work('2023-06-06', '09:00:30', '18:00:00');  // 7時間59分30秒（秒まで比べるので遅刻）
        $this->work('2023-06-15', '10:00:00', null);        // 退勤前なので、集計にも回数にも入らない
        $this->work('2023-06-07', '07:00:00', '23:00:00', User::factory()->create());  // ほかの人

        $this->actingAs($this->user)->get('/attendance/report')
            ->assertOk()
            // 合計 49時間44分30秒・残業 4時間・平均（6日）8時間17分27秒。分は切り捨て
            ->assertViewHas('summary', [
                'total_work_minutes' => 2984,
                'total_overtime_minutes' => 240,
                'avg_work_minutes' => 497,
            ])
            ->assertViewHas('monthlyTrend', [
                ['month' => '2023/01', 'work_minutes' => 0, 'overtime_minutes' => 0],
                ['month' => '2023/02', 'work_minutes' => 480, 'overtime_minutes' => 0],
                ['month' => '2023/03', 'work_minutes' => 0, 'overtime_minutes' => 0],
                ['month' => '2023/04', 'work_minutes' => 0, 'overtime_minutes' => 0],
                ['month' => '2023/05', 'work_minutes' => 435, 'overtime_minutes' => 0],
                ['month' => '2023/06', 'work_minutes' => 2069, 'overtime_minutes' => 240],
            ])
            ->assertViewHas('anomalies', [
                'late_count' => 2,
                'early_leave_count' => 1,
                'long_work_count' => 1,
            ])
            ->assertSee('49h 44m');
    }

    // 勤怠の無いユーザーでも、エラーにならず、どれも 0 になる（ID20-3）
    public function test_user_without_records_gets_zero(): void
    {
        $this->actingAs($this->user)->get('/attendance/report')
            ->assertOk()
            ->assertViewHas('summary', ['total_work_minutes' => 0, 'total_overtime_minutes' => 0, 'avg_work_minutes' => 0])
            ->assertViewHas('anomalies', ['late_count' => 0, 'early_leave_count' => 0, 'long_work_count' => 0])
            ->assertViewHas('monthlyTrend', fn (array $trend) => count($trend) === 6
                && collect($trend)->every(fn (array $row) => $row['work_minutes'] === 0 && $row['overtime_minutes'] === 0));
    }

    // ダミーデータの user1 で開くと、開発プロセスに書かれた予測値と一致する
    public function test_seeded_user1_matches_predicted_values(): void
    {
        // 予測値は「今日」を基準にしたダミーデータで決まるので、時刻の固定を外す
        $this->travelBack();
        $this->seed();
        $user1 = User::where('email', 'user1@example.com')->first();

        $this->actingAs($user1)->get('/attendance/report')
            ->assertOk()
            // 744時間・10時間・8時間5分
            ->assertViewHas('summary', [
                'total_work_minutes' => 744 * 60,
                'total_overtime_minutes' => 10 * 60,
                'avg_work_minutes' => 8 * 60 + 5,
            ])
            ->assertViewHas('anomalies', [
                'late_count' => 2,
                'early_leave_count' => 1,
                'long_work_count' => 1,
            ]);
    }
}
