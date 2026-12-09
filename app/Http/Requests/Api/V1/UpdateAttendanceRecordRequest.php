<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use Illuminate\Validation\Rule;

// 公開API の勤怠更新の入力チェック（AP04・FN061）。エラーの文と authorize() は登録と同じものを引き継ぐ
class UpdateAttendanceRecordRequest extends StoreAttendanceRecordRequest
{
    /**
     * 決まりは登録（AP03）と同じ。PATCH で一部だけ送られてもよいように、どれも sometimes を付ける
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // URL の {attendanceRecord} から Laravel が探した、更新しようとしている勤怠
        /** @var AttendanceRecord $attendanceRecord */
        $attendanceRecord = $this->route('attendanceRecord');

        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                // この勤怠自身は数えず、持ち主（管理者が直すときも、ログイン中の人ではなく持ち主）の勤怠だけで重なりを調べる
                Rule::unique('attendance_records')->ignore($attendanceRecord)->where('user_id', $attendanceRecord->user_id),
            ],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['sometimes', 'nullable', 'date_format:H:i:s', 'after:clock_in'],
            'comment' => ['sometimes', 'nullable', 'max:255'],
        ];
    }
}
