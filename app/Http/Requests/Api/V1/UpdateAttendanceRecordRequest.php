<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use Illuminate\Validation\Rule;

// 公開API の勤怠更新の入力チェック（AP04・FN061）
class UpdateAttendanceRecordRequest extends StoreAttendanceRecordRequest
{
    /**
     * この勤怠を更新してよい人か（FN067）。入力チェックより先に動くので、他人には 422 ではなく 403 を返せる
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('attendanceRecord'));
    }

    /**
     * 決まりは登録（AP03）と同じ。PATCH で一部だけ送られてもよいように、どれも sometimes を付ける
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var AttendanceRecord $attendanceRecord */
        $attendanceRecord = $this->route('attendanceRecord');

        // PATCH で退勤だけ送られたときは、保存済みの出勤と比べる
        $clockIn = $this->input('clock_in', $attendanceRecord->clock_in);

        $clockInRules = ['sometimes', 'required', 'date_format:H:i:s'];
        // 出勤だけ送られたときは、保存済みの退勤と比べる（両方あれば退勤の側の after で調べる）
        if (! $this->has('clock_out') && $attendanceRecord->clock_out !== null) {
            $clockInRules[] = 'before:'.$attendanceRecord->clock_out;
        }

        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                // 管理者が直すときも、ログイン中の人ではなく持ち主の勤怠で重なりを調べる
                Rule::unique('attendance_records')->ignore($attendanceRecord)->where('user_id', $attendanceRecord->user_id),
            ],
            'clock_in' => $clockInRules,
            'clock_out' => ['sometimes', 'nullable', 'date_format:H:i:s', 'after:'.$clockIn],
            'comment' => ['sometimes', 'nullable', 'max:255'],
        ];
    }

    /**
     * エラーの文。登録（FN060）の文に、出勤だけ送られたときの文を1つ足す
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'clock_in.before' => '出勤時刻は退勤時刻より前の時刻を指定してください。',
        ]);
    }
}
