<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

// 公開API の書き込み系で、勤怠を操作してよいかを決める（FN067）。本人か管理者だけ
class AttendanceRecordPolicy
{
    /**
     * どの操作でも、先にここを通る。管理者なら、下のメソッドを見ずに許す
     *
     * @return bool|null true なら許す。null なら、下の各メソッドで決める
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->admin_status ? true : null;
    }

    /**
     * 勤怠を更新してよいか（AP04）。本人の勤怠だけ（削除と同じ決まり）
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    /**
     * 勤怠を削除してよいか（AP05）。本人の勤怠だけ
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        // 比べた結果がそのまま true / false なので、それを返す
        return $user->id === $attendanceRecord->user_id;
    }
}
