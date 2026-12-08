<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;

// 公開API の勤怠（US017。FN063 で Web 用とは別のコントローラーにする）
class AttendanceRecordController extends Controller
{
    /**
     * 勤怠詳細を、ユーザー・休憩・修正申請と一緒に返す（AP02・FN059）
     *
     * @param  AttendanceRecord  $attendanceRecord  URL の {attendanceRecord} の番号から Laravel が探した勤怠
     * @return AttendanceRecordResource JSON の { "data": { ... } } になる
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        // 詳細では関連を全部読む。Resource は読んだ関連だけを JSON に入れる
        $attendanceRecord->load(['user', 'breaks', 'applications']);

        return new AttendanceRecordResource($attendanceRecord);
    }
}
