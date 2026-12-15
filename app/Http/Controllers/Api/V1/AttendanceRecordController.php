<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

// 公開API の勤怠（US017。FN063 で Web 用とは別のコントローラーにする）
class AttendanceRecordController extends Controller
{
    /**
     * 勤怠一覧を、新しい日付から順にページに分けて返す（AP01・FN058）
     *
     * @param  IndexAttendanceRecordRequest  $request  絞り込み（user_id・date・month）とページ（page・per_page）。どれも任意
     * @return AnonymousResourceCollection JSON の { "data": [...], "links": {...}, "meta": {...} } になる
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        // 一覧でも、ユーザーと休憩を一緒に読む（休憩の合計を出すため。N+1 対策）
        $attendanceRecords = AttendanceRecord::with(['user', 'breaks'])
            // 送られた絞り込みだけを効かせる。when() は、1番目の値が空なら何もしない
            // その人の勤怠だけ
            ->when($request->input('user_id'), fn ($query, $userId) => $query->where('user_id', $userId))
            // その日の勤怠だけ
            ->when($request->input('date'), fn ($query, $date) => $query->where('date', $date))
            // その月の勤怠だけ（'2023-06' なら、'2023-06-' で始まる日付）
            ->when($request->input('month'), fn ($query, $month) => $query->where('date', 'like', $month.'-%'))
            ->latest('date')
            // 同じ日付の勤怠が並んでも、ページをまたいで重なったり抜けたりしないよう、id でも並べる
            ->orderByDesc('id')
            // 1ページの件数は、送られなければ 20
            ->paginate($request->input('per_page', 20));

        return AttendanceRecordResource::collection($attendanceRecords);
    }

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

    /**
     * ログイン中のユーザーの勤怠を1日分登録し、201 で返す（AP03・FN060）
     *
     * @param  StoreAttendanceRecordRequest  $request  date・clock_in・clock_out・comment（入力チェック済み）
     * @return JsonResponse 登録した勤怠の { "data": { ... } }。ステータスは 201
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        // user_id は送られた値ではなく、ログイン中のユーザーから付ける（他人の勤怠を作れないように）
        $attendanceRecord = $request->user()->attendanceRecords()->create($request->validated());
        $attendanceRecord->load(['user', 'breaks']);

        return (new AttendanceRecordResource($attendanceRecord))->response()->setStatusCode(201);
    }

    /**
     * 勤怠を更新し、200 で返す（AP04・FN061）
     *
     * @param  UpdateAttendanceRecordRequest  $request  送られた項目だけ（入力チェック済み）
     * @param  AttendanceRecord  $attendanceRecord  URL の番号から Laravel が探した勤怠
     * @return AttendanceRecordResource 更新後の勤怠の { "data": { ... } }
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        // 本人か管理者かは、UpdateAttendanceRecordRequest の authorize() が入力チェックより先に確かめ済み
        $attendanceRecord->update($request->validated());
        $attendanceRecord->load(['user', 'breaks']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 勤怠を削除し、204 で返す。休憩と修正申請も DB の決まりで一緒に消える（AP05・FN062）
     *
     * @param  AttendanceRecord  $attendanceRecord  URL の番号から Laravel が探した勤怠
     * @return Response 中身の無い 204
     */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        // 本人か管理者でなければ、ここで止まって 403 になる（AttendanceRecordPolicy の delete）
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->noContent();
    }
}
