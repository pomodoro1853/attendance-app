<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// 公開API の勤怠の形（FN064）。一覧と詳細で同じものを使い、関連は読み込んだときだけ出す
class AttendanceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            // 関連は total_break_time より前に置く（total_break_time が休憩を自動で読み込むため、後ろだと whenLoaded が「読み込み済み」と見てしまう）
            'user' => new UserResource($this->whenLoaded('user')),
            'breaks' => AttendanceBreakResource::collection($this->whenLoaded('breaks')),
            'applications' => ApplicationResource::collection($this->whenLoaded('applications')),
            'date' => $this->date,
            'clock_in' => $this->clock_in,
            'clock_out' => $this->clock_out,
            // 08:00 の形（アクセサ）。退勤前は null
            'total_time' => $this->total_time,
            'total_break_time' => $this->total_break_time,
            'comment' => $this->comment,
        ];
    }
}
