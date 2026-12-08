<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// 勤怠の API で出す修正申請。仕様書に項目の指定が無いので、申請した内容と状態を出す
class ApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // 「承認待ち」「承認済み」の文字（アクセサ）
            'approval_status' => $this->approval_status,
            'new_date' => $this->new_date->format('Y-m-d'),
            'new_clock_in' => $this->new_clock_in,
            'new_clock_out' => $this->new_clock_out,
            'comment' => $this->comment,
        ];
    }
}
