<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US013 スタッフ別勤怠一覧の CSV 出力（管理者。FN045）
class StaffAttendanceCsvTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2023-06-15 10:00:00');

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        $this->staff = User::factory()->create(['name' => '一般太郎']);
    }

    // 管理者で「CSV出力」を押す（画面のフォームと同じ2つの隠し欄を送る）
    private function export(string $yearMonth): TestResponse
    {
        return $this->actingAs($this->admin)->post('/export', [
            'user_id' => $this->staff->id,
            'year_month' => $yearMonth,
        ]);
    }

    // CSV の中身を、1行ずつの並びにする
    private function csvLines(TestResponse $response): array
    {
        return explode("\n", rtrim($response->streamedContent(), "\n"));
    }

    // 選んだ月の勤怠が、画面と同じ列・同じ形で、1日1行の CSV としてダウンロードされる（FN045）
    public function test_csv_of_selected_month_is_downloaded(): void
    {
        $record = AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-06-01']);
        AttendanceBreak::factory()->for($record, 'attendanceRecord')->create();

        $response = $this->export('2023-06');

        $response->assertOk()->assertDownload('attendance_'.$this->staff->id.'_2023-06.csv');
        $lines = $this->csvLines($response);
        // 先頭は BOM と見出し。続けて6月の30日分
        $this->assertSame("\u{FEFF}日付,出勤,退勤,休憩,合計", $lines[0]);
        $this->assertCount(31, $lines);
        $this->assertSame('06/01(木),09:00,18:00,1:00,8:00', $lines[1]);
        // 打刻の無い日は、日付だけで、ほかは空
        $this->assertSame('06/02(金),,,,', $lines[2]);
        $this->assertSame('06/30(金),,,,', $lines[30]);
    }

    // ほかの人の勤怠と、ほかの月の勤怠は入らない
    public function test_csv_excludes_other_users_and_other_months(): void
    {
        AttendanceRecord::factory()->create(['date' => '2023-06-02', 'clock_in' => '07:45:00']);
        AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-07-03', 'clock_in' => '09:20:00']);

        $csv = $this->export('2023-06')->streamedContent();

        $this->assertStringNotContainsString('07:45', $csv);
        $this->assertStringNotContainsString('09:20', $csv);
    }

    // 一般ユーザーは CSV を出せない（403）
    public function test_general_user_cannot_export(): void
    {
        $this->actingAs($this->staff)
            ->post('/export', ['user_id' => $this->staff->id, 'year_month' => '2023-06'])
            ->assertForbidden();
    }

    // 無いユーザーの番号を送ると 404
    public function test_unknown_user_returns_404(): void
    {
        $this->actingAs($this->admin)
            ->post('/export', ['user_id' => 9999, 'year_month' => '2023-06'])
            ->assertNotFound();
    }
}
