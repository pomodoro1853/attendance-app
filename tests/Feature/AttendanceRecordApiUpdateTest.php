<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// US017 公開API の勤怠更新と権限（AP04・FN061・FN067・FN068。テストケース一覧 ID18・ID19）
class AttendanceRecordApiUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        // ユーザーの番号と勤怠の番号が同じにならないよう、先に2人作っておく（取り違えて比べても通ってしまうのを防ぐ）
        User::factory()->count(2)->create();
        $this->owner = User::factory()->create(['name' => '山田太郎']);
        $this->record = AttendanceRecord::factory()->for($this->owner)->create([
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data  送る中身
     */
    private function putRecord(int $id, array $data): TestResponse
    {
        return $this->putJson('/api/v1/attendance-records/'.$id, $data);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->admin_status = true;
        $admin->save();

        return $admin;
    }

    // 本人が PUT で送ると 200 で返り、勤怠が更新される（ID18-3・ID19-2・FN061）
    public function test_owner_can_update_own_record(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, [
            'date' => '2023-06-05',
            'clock_in' => '10:00:00',
            'clock_out' => '19:30:00',
            'comment' => '電車遅延',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $this->record->id)
            ->assertJsonPath('data.user.name', '山田太郎')
            ->assertJsonPath('data.date', '2023-06-05')
            ->assertJsonPath('data.breaks', []);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->record->id,
            'date' => '2023-06-05',
            'clock_in' => '10:00:00',
            'clock_out' => '19:30:00',
            'comment' => '電車遅延',
        ]);
    }

    // PATCH で備考だけ送ると、備考だけが変わり、ほかはそのまま
    public function test_patch_updates_only_sent_fields(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['comment' => '直行'])
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->record->id,
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '直行',
        ]);
    }

    // 日付を変えずに送っても、自分自身とは重ならないので通る（FN061「date の unique は自身を除外」）
    public function test_same_date_as_itself_is_allowed(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, ['date' => '2023-06-01', 'clock_in' => '08:30:00'])
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_in' => '08:30:00']);
    }

    // 同じ人のほかの勤怠と同じ日付にすると、422 と FN060 の文が返る
    public function test_date_of_own_other_record_returns_422(): void
    {
        AttendanceRecord::factory()->for($this->owner)->create(['date' => '2023-06-02']);
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, ['date' => '2023-06-02', 'clock_in' => '09:00:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'この日付の勤怠は既に登録されています。');
    }

    // ほかの人が同じ日付の勤怠を持っていても、重なりにはならない
    public function test_date_of_other_users_record_is_allowed(): void
    {
        AttendanceRecord::factory()->for(User::factory())->create(['date' => '2023-06-02']);
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, ['date' => '2023-06-02', 'clock_in' => '09:00:00'])
            ->assertOk();
    }

    // 管理者がほかの人の勤怠を直すときは、管理者ではなく、勤怠の持ち主の日付と比べる
    public function test_admin_update_checks_owner_dates(): void
    {
        $admin = $this->makeAdmin();
        // 管理者自身の勤怠（6/3）と、持ち主のほかの勤怠（6/2）
        AttendanceRecord::factory()->for($admin)->create(['date' => '2023-06-03']);
        AttendanceRecord::factory()->for($this->owner)->create(['date' => '2023-06-02']);
        Sanctum::actingAs($admin);

        // 持ち主がもう持っている日付にはできない
        $this->putRecord($this->record->id, ['date' => '2023-06-02', 'clock_in' => '09:00:00'])
            ->assertUnprocessable();
        // 管理者が持っている日付は、持ち主とは関係ないのでできる
        $this->putRecord($this->record->id, ['date' => '2023-06-03', 'clock_in' => '09:00:00'])
            ->assertOk();
    }

    // 入力の決まりは登録と同じ。退勤が出勤より前なら 422（FN061「エラーメッセージは FN060 と同等」）
    public function test_invalid_data_returns_422(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, ['clock_in' => '18:00:00', 'clock_out' => '09:00:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。')
            // 両方送ったときは退勤の側だけで知らせ、同じ間違いを2回出さない
            ->assertJsonMissingValidationErrors(['clock_in']);
    }

    // PATCH で退勤だけ送ると、保存済みの出勤（09:00）と比べる。それより前なら 422
    public function test_clock_out_only_is_compared_with_saved_clock_in(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['clock_out' => '08:00:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。');

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_out' => '18:00:00']);
    }

    // PATCH で退勤だけ送り、保存済みの出勤より後なら更新できる
    public function test_clock_out_only_after_saved_clock_in_is_allowed(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['clock_out' => '20:00:00'])
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_out' => '20:00:00']);
    }

    // 出勤も一緒に送ったときは、保存済みではなく送った出勤と比べる（保存済み 09:00 より前でも通る）
    public function test_sent_clock_in_is_used_over_saved_one(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putRecord($this->record->id, ['clock_in' => '07:00:00', 'clock_out' => '08:30:00'])
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->record->id,
            'clock_in' => '07:00:00',
            'clock_out' => '08:30:00',
        ]);
    }

    // PATCH で出勤だけ送ると、保存済みの退勤（18:00）と比べる。それより後なら 422
    public function test_clock_in_only_is_compared_with_saved_clock_out(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['clock_in' => '19:00:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.clock_in.0', '出勤時刻は退勤時刻より前の時刻を指定してください。');

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_in' => '09:00:00']);
    }

    // PATCH で出勤だけ送り、保存済みの退勤より前なら更新できる
    public function test_clock_in_only_before_saved_clock_out_is_allowed(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['clock_in' => '08:00:00'])
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_in' => '08:00:00']);
    }

    // まだ退勤していない勤怠なら、出勤だけ送っても比べる相手が無いので通る
    public function test_clock_in_only_is_allowed_when_clock_out_is_empty(): void
    {
        $this->record->update(['clock_out' => null]);
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/attendance-records/'.$this->record->id, ['clock_in' => '19:00:00'])
            ->assertOk();
    }

    // ほかの一般ユーザーの勤怠は更新できず、403 と決まった JSON が返る（ID19-3・FN067・FN068）
    public function test_other_user_gets_403(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putRecord($this->record->id, ['comment' => '書き換え'])
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'comment' => null]);
    }

    // ほかの人の勤怠に正しくない中身を送っても、入力チェックの 422 より先に 403 が返る（FN067。エラーの文から他人の勤怠の様子を知られないため）
    public function test_other_user_gets_403_even_with_invalid_data(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putRecord($this->record->id, ['clock_in' => 'abc'])
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
    }

    // 管理者は、ほかの人の勤怠も更新できる（FN067 の「本人または管理者」）
    public function test_admin_can_update_others_record(): void
    {
        Sanctum::actingAs($this->makeAdmin());

        $this->putRecord($this->record->id, ['comment' => '管理者が修正'])->assertOk();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'comment' => '管理者が修正']);
    }

    // 無い番号の勤怠を更新しようとすると 404（ID18-3・FN061）
    public function test_missing_record_returns_404(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putRecord(99999, ['comment' => 'x'])
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    // ログインしていないと 401 で、勤怠は変わらない（ID19-1・FN066）
    public function test_guest_gets_401(): void
    {
        $this->putRecord($this->record->id, ['comment' => '書き換え'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'comment' => null]);
    }
}
