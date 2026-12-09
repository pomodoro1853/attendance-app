<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// US017 公開API の勤怠削除と権限（AP05・FN062・FN067・FN068。テストケース一覧 ID18・ID19）
class AttendanceRecordApiDestroyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        // ユーザーの番号と勤怠の番号が同じにならないよう、先に2人作っておく（取り違えて比べても通ってしまうのを防ぐ）
        User::factory()->count(2)->create();
        $this->owner = User::factory()->create();
        $this->record = AttendanceRecord::factory()->for($this->owner)->create(['date' => '2023-06-01']);
    }

    private function deleteRecord(int $id): TestResponse
    {
        return $this->deleteJson('/api/v1/attendance-records/'.$id);
    }

    // 本人は自分の勤怠を削除でき、204 が返る。休憩と修正申請も一緒に消える（ID18-4・ID19-2・FN062）
    public function test_owner_can_delete_own_record(): void
    {
        AttendanceBreak::factory()->for($this->record, 'attendanceRecord')->create();
        Application::factory()->for($this->record, 'attendanceRecord')->create();
        Sanctum::actingAs($this->owner);

        $this->deleteRecord($this->record->id)->assertNoContent();

        $this->assertDatabaseMissing('attendance_records', ['id' => $this->record->id]);
        $this->assertDatabaseCount('breaks', 0);
        $this->assertDatabaseCount('applications', 0);
    }

    // ほかの一般ユーザーの勤怠は削除できず、403 と決まった JSON が返る（ID19-3・FN067・FN068）
    public function test_other_user_gets_403(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->deleteRecord($this->record->id)
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id]);
    }

    // 管理者は、ほかの人の勤怠も削除できる（FN067 の「本人または管理者」）
    public function test_admin_can_delete_others_record(): void
    {
        $admin = User::factory()->create();
        $admin->admin_status = true;
        $admin->save();
        Sanctum::actingAs($admin);

        $this->deleteRecord($this->record->id)->assertNoContent();

        $this->assertDatabaseMissing('attendance_records', ['id' => $this->record->id]);
    }

    // 無い番号の勤怠を削除しようとすると 404（ID18-4・FN062）
    public function test_missing_record_returns_404(): void
    {
        Sanctum::actingAs($this->owner);

        $this->deleteRecord(99999)
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    // ログインしていないと 401 で、勤怠は消えない（ID19-1・FN066）
    public function test_guest_gets_401(): void
    {
        $this->deleteRecord($this->record->id)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id]);
    }
}
