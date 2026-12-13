<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// US017 公開API の勤怠登録（AP03・FN060・FN065・FN066。テストケース一覧 ID18・ID19）
class AttendanceRecordApiStoreTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => '山田太郎']);
    }

    // 正しいデータを送ると 201 で返り、ログイン中のユーザーの勤怠が作られる（ID18-1・FN060）
    public function test_store_creates_record_for_logged_in_user(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', [
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務',
        ])
            ->assertCreated()
            ->assertJsonPath('data.user.name', '山田太郎')
            ->assertJsonPath('data.date', '2023-06-01')
            ->assertJsonPath('data.total_time', '09:00')
            ->assertJsonPath('data.breaks', []);

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $this->user->id,
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '在宅勤務',
        ]);
    }

    // 送られた user_id は使わず、ログイン中のユーザーの勤怠になる（他人の勤怠を作れない）
    public function test_user_id_in_body_is_ignored(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', [
            'user_id' => $other->id,
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
        ])->assertCreated();

        $this->assertDatabaseHas('attendance_records', ['user_id' => $this->user->id, 'date' => '2023-06-01']);
        $this->assertDatabaseMissing('attendance_records', ['user_id' => $other->id]);
    }

    // 退勤と備考は送らなくてよい（退勤前の登録）
    public function test_clock_out_and_comment_are_optional(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', ['date' => '2023-06-01', 'clock_in' => '09:00:00'])
            ->assertCreated()
            ->assertJsonPath('data.clock_out', null)
            ->assertJsonPath('data.total_time', null);
    }

    // 必須の項目が無いと、422 と日本語のエラーが返る（ID18-2・FN060）
    public function test_required_fields_are_validated(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'date' => '勤怠日は必須です。',
                'clock_in' => '出勤時刻は必須です。',
            ]);
    }

    // 形の違い・退勤が出勤より前・備考の長さで、FN060 の文が返る
    public function test_formats_and_order_are_validated(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', [
            'date' => '2023/06/01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'comment' => str_repeat('あ', 256),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'date' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
                'clock_in' => '出勤時刻は HH:MM:SS 形式で指定してください。',
                'clock_out' => '退勤時刻は HH:MM:SS 形式で指定してください。',
                'comment' => '備考は 255 文字以内で入力してください。',
            ]);

        $this->postJson('/api/v1/attendance-records', [
            'date' => '2023-06-01',
            'clock_in' => '18:00:00',
            'clock_out' => '09:00:00',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。']);
    }

    // 同じ人が同じ日の勤怠をもう一度登録すると 422（FN060 の user_id × date の重複）
    public function test_same_date_for_same_user_is_rejected(): void
    {
        AttendanceRecord::factory()->for($this->user)->create(['date' => '2023-06-01']);
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', ['date' => '2023-06-01', 'clock_in' => '09:00:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date' => 'この日付の勤怠は既に登録されています。']);
    }

    // ほかの人が同じ日に勤怠を持っていても、自分は登録できる（重複はその人の中だけで見る）
    public function test_same_date_for_another_user_is_allowed(): void
    {
        AttendanceRecord::factory()->for(User::factory()->create())->create(['date' => '2023-06-01']);
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/attendance-records', ['date' => '2023-06-01', 'clock_in' => '09:00:00'])
            ->assertCreated();
    }

    // ログインしていないと 401 と決まった JSON が返り、勤怠は作られない（ID19-1・FN066）
    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/v1/attendance-records', ['date' => '2023-06-01', 'clock_in' => '09:00:00'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertDatabaseCount('attendance_records', 0);
    }

    // Accept ヘッダが無くても、トークンなしの登録はログイン画面へ飛ばさず 401 の JSON を返す（FN066）
    public function test_unauthenticated_request_without_accept_header_returns_json_401(): void
    {
        $this->post('/api/v1/attendance-records', ['date' => '2023-06-01', 'clock_in' => '09:00:00'])
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    // Accept ヘッダが無くても、入力の誤りは前の画面へ戻さず 422 の JSON を返す（FN065）
    public function test_invalid_request_without_accept_header_returns_json_422(): void
    {
        Sanctum::actingAs($this->user);

        $this->post('/api/v1/attendance-records', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date', 'clock_in']);
    }
}
