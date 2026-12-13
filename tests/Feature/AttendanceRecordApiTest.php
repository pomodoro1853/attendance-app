<?php

namespace Tests\Feature;

use App\Http\Resources\AttendanceRecordResource;
use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// US017 公開API（FN057〜FN068。テストケース一覧 ID17〜19）
class AttendanceRecordApiTest extends TestCase
{
    use RefreshDatabase;

    // 勤怠詳細が、ユーザー・休憩・修正申請と一緒に JSON で返る。ログインしていなくても取れる（ID17-2・FN059）
    public function test_show_returns_record_with_user_breaks_and_applications(): void
    {
        $record = AttendanceRecord::factory()
            ->for(User::factory()->create(['name' => '山田太郎']))
            ->create(['date' => '2023-06-01', 'comment' => '在宅勤務']);
        $break = AttendanceBreak::factory()->for($record, 'attendanceRecord')->create();
        $application = Application::factory()->for($record, 'attendanceRecord')->create();

        $this->getJson('/api/v1/attendance-records/'.$record->id)
            ->assertOk()
            ->assertJson(['data' => [
                'id' => $record->id,
                'user_id' => $record->user_id,
                'user' => ['id' => $record->user_id, 'name' => '山田太郎'],
                'date' => '2023-06-01',
                'clock_in' => '09:00:00',
                'clock_out' => '18:00:00',
                'total_time' => '08:00',
                'total_break_time' => '01:00',
                'comment' => '在宅勤務',
                'breaks' => [['id' => $break->id, 'break_in' => '12:00:00', 'break_out' => '13:00:00']],
                'applications' => [['id' => $application->id, 'approval_status' => '承認待ち', 'new_date' => '2023-06-01']],
            ]]);
    }

    // 関連を読み込んでいない勤怠では、user・breaks・applications を出さない（FN064 の whenLoaded。一覧で使う形）
    public function test_relations_are_omitted_when_not_loaded(): void
    {
        $record = AttendanceRecord::factory()->create();

        // resolve() は、Resource が実際に JSON にする配列を返す
        $data = (new AttendanceRecordResource(AttendanceRecord::find($record->id)))->resolve();

        $this->assertSame($record->id, $data['id']);
        $this->assertArrayNotHasKey('user', $data);
        $this->assertArrayNotHasKey('breaks', $data);
        $this->assertArrayNotHasKey('applications', $data);
    }

    // 無い番号の勤怠を API で開くと、404 と決まった形の JSON が返る（ID17-3・エラーレスポンスの統一）
    public function test_missing_record_returns_404_json(): void
    {
        $this->getJson('/api/v1/attendance-records/99999')
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    // API 以外の画面の 404 は、これまでどおり（API 用の文は出さない。api/* のパスだけ）
    public function test_web_404_is_not_changed(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create();
        $admin->admin_status = true;
        $admin->save();

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/9999');

        // JSON は日本語を \uXXXX の形に変えて送るので、文字で探すと見逃す。JSON ではない（普段の画面）ことで確かめる
        $response->assertNotFound();
        $this->assertStringNotContainsString('application/json', $response->headers->get('Content-Type'));
    }

    // API でも、URL そのものが無いときは勤怠の文を出さない（仕様の対象は ModelNotFoundException だけ）
    public function test_unknown_api_url_does_not_use_record_message(): void
    {
        $this->getJson('/api/v1/unknown')
            ->assertNotFound()
            ->assertJsonMissing(['error' => '勤怠情報が見つかりませんでした。']);
    }

    // まだ終わっていない休憩は、休憩の合計に入れない（今の時刻までの長さを足してしまわない）
    public function test_unfinished_break_is_not_counted_in_total_break_time(): void
    {
        $this->travelTo('2023-06-01 16:00:00');
        $record = AttendanceRecord::factory()->create(['date' => '2023-06-01', 'clock_out' => null]);
        $record->breaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $record->breaks()->create(['break_in' => '15:00:00', 'break_out' => null]);

        $this->getJson('/api/v1/attendance-records/'.$record->id)
            ->assertOk()
            ->assertJsonPath('data.total_break_time', '01:00');
    }
}
