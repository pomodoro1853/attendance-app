<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// US017 公開API の勤怠一覧（AP01・FN058・FN065。テストケース一覧 ID17）
class AttendanceRecordApiIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $taro;

    private User $hanako;

    protected function setUp(): void
    {
        parent::setUp();
        $this->taro = User::factory()->create(['name' => '山田太郎']);
        $this->hanako = User::factory()->create(['name' => '佐藤花子']);
    }

    // $user の勤怠を1日作る
    private function work(User $user, string $date): AttendanceRecord
    {
        return AttendanceRecord::factory()->for($user)->create(['date' => $date]);
    }

    // URL の勤怠一覧の日付を、上から順に並べたもの
    private function datesOf(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('date')->all();
    }

    // 一覧が data と meta つきの JSON で返る。新しい日付から順で、ユーザーと休憩も入る（ID17-1・FN058）
    public function test_index_returns_data_and_meta(): void
    {
        $old = $this->work($this->taro, '2023-06-01');
        AttendanceBreak::factory()->for($old, 'attendanceRecord')->create();
        $this->work($this->taro, '2023-06-02');

        $this->getJson('/api/v1/attendance-records')
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.date', '2023-06-02')
            ->assertJsonPath('data.1.user.name', '山田太郎')
            ->assertJsonPath('data.1.breaks.0.break_in', '12:00:00')
            ->assertJsonPath('data.1.total_break_time', '01:00')
            // 申請は一覧では読まないので出さない
            ->assertJsonMissingPath('data.0.applications');
    }

    // user_id で、その人の勤怠だけに絞り込める（FN058）
    public function test_index_filters_by_user_id(): void
    {
        $this->work($this->taro, '2023-06-01');
        $this->work($this->hanako, '2023-06-02');

        $this->assertSame(['2023-06-02'], $this->datesOf('/api/v1/attendance-records?user_id='.$this->hanako->id));
    }

    // date で、その日の勤怠だけに絞り込める（FN058）
    public function test_index_filters_by_date(): void
    {
        $this->work($this->taro, '2023-06-01');
        $this->work($this->taro, '2023-06-02');
        $this->work($this->hanako, '2023-06-02');

        $this->assertSame(['2023-06-02', '2023-06-02'], $this->datesOf('/api/v1/attendance-records?date=2023-06-02'));
    }

    // month で、その月の勤怠だけに絞り込める。月の最初と最後の日も入る（FN058）
    public function test_index_filters_by_month(): void
    {
        foreach (['2023-05-31', '2023-06-01', '2023-06-30', '2023-07-01'] as $date) {
            $this->work($this->taro, $date);
        }

        $this->assertSame(['2023-06-30', '2023-06-01'], $this->datesOf('/api/v1/attendance-records?month=2023-06'));
    }

    // 絞り込みは組み合わせられる（user_id と month の両方に合うものだけ）
    public function test_index_combines_filters(): void
    {
        $this->work($this->taro, '2023-06-01');
        $this->work($this->hanako, '2023-06-01');
        $this->work($this->hanako, '2023-07-01');

        $this->assertSame(['2023-06-01'], $this->datesOf('/api/v1/attendance-records?user_id='.$this->hanako->id.'&month=2023-06'));
    }

    // per_page と page で、ページを分けて取れる（FN058）
    public function test_index_paginates_with_per_page_and_page(): void
    {
        foreach (['2023-06-01', '2023-06-02', '2023-06-03'] as $date) {
            $this->work($this->taro, $date);
        }

        $this->getJson('/api/v1/attendance-records?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', '2023-06-01');
    }

    // per_page が 100 を超えると 422 と日本語のエラーが返る（FN058 の最大 100・FN065）
    public function test_per_page_over_100_is_rejected(): void
    {
        $this->getJson('/api/v1/attendance-records?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page' => '1ページの件数は1〜100の数字で指定してください。']);
    }

    // month が YYYY-MM の形でないと 422 と日本語のエラーが返る（FN065）
    public function test_invalid_month_is_rejected(): void
    {
        $this->getJson('/api/v1/attendance-records?month=2023/06')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => '年月はYYYY-MMの形式で指定してください。']);
    }
}
