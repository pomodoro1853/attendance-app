<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    // 何も指定しなければ「勤怠1件に対する、承認待ちの修正申請（9:00〜18:00・電車遅延のため）」を作る
    public function definition(): array
    {
        return [
            // attendance_record_id を先に書く。下の user_id は、この勤怠の持ち主を使うため
            'attendance_record_id' => AttendanceRecord::factory(),
            'user_id' => fn (array $attributes) => AttendanceRecord::find($attributes['attendance_record_id'])->user_id,
            'new_date' => '2023-06-01',
            'new_clock_in' => '09:00:00',
            'new_clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
            'approval_status' => Application::STATUS_PENDING,
        ];
    }

    // 承認済みの申請にする
    public function approved(): static
    {
        return $this->state(fn () => ['approval_status' => Application::STATUS_APPROVED]);
    }
}
