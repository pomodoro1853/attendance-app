<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US014 申請一覧（管理者。FN047〜FN049。テストケース一覧 ID15 の一覧の2件）
class AdminApplicationListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AttendanceRecord $taroRecord;

    private AttendanceRecord $hanakoRecord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // 申請日時（created_at）が 2023/06/02 になるように、今の時刻を固定する
        $this->travelTo('2023-06-02 10:00:00');

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        // 「全員の申請」を確かめるため、申請する人を2人用意する
        $this->taroRecord = AttendanceRecord::factory()
            ->for(User::factory()->create(['name' => '一般太郎']))->create(['date' => '2023-06-01']);
        $this->hanakoRecord = AttendanceRecord::factory()
            ->for(User::factory()->create(['name' => '一般花子']))->create(['date' => '2023-06-01']);
    }

    // 管理者で申請一覧を開く
    private function openList(): TestResponse
    {
        return $this->actingAs($this->admin)->get('/stamp_correction_request/list');
    }

    // 「承認待ち」に、全員の承認待ちの申請が出る（ID15・FN047-1）
    public function test_all_users_pending_applications_are_displayed(): void
    {
        Application::factory()->for($this->taroRecord, 'attendanceRecord')->create(['comment' => '太郎の理由']);
        Application::factory()->for($this->hanakoRecord, 'attendanceRecord')->create(['comment' => '花子の理由']);

        $this->openList()->assertSeeInOrder(['id="content1"', '太郎の理由', '花子の理由', 'id="content2"'], false);
    }

    // 「承認済み」に、全員の承認済みの申請が出る（ID15・FN048-1）
    public function test_all_users_approved_applications_are_displayed(): void
    {
        Application::factory()->approved()->for($this->taroRecord, 'attendanceRecord')->create(['comment' => '太郎の理由']);
        Application::factory()->approved()->for($this->hanakoRecord, 'attendanceRecord')->create(['comment' => '花子の理由']);

        $this->openList()->assertSeeInOrder(['id="content1"', 'id="content2"', '太郎の理由', '花子の理由'], false);
    }

    // 1行に、状態・名前・対象日時・申請理由・申請日時が、画面と同じ順で出る（FN047-2・FN048-2）
    public function test_row_shows_same_items_as_ui(): void
    {
        Application::factory()->for($this->taroRecord, 'attendanceRecord')->create();

        $this->openList()->assertSeeInOrder(['承認待ち', '一般太郎', '2023/06/01', '電車遅延のため', '2023/06/02']);
    }

    // 「詳細」のリンクが、その申請の承認画面を指す（FN049）。開いた先の画面は次に作る
    public function test_detail_link_points_to_approval_screen(): void
    {
        $application = Application::factory()->for($this->taroRecord, 'attendanceRecord')->create();

        $this->openList()->assertSee('href="'.url('/stamp_correction_request/approve/'.$application->id).'"', false);
    }
}
