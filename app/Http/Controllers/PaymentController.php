<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Models\Xe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function verifyPayment(Request $request, $id)
    {
        $taiKhoan = $request->user('sanctum');
        $booking = Booking::find((int) $id);

        if (! $booking) {
            return response()->json([
                'status' => 0,
                'message' => 'Không tìm thấy đơn đặt xe.',
            ], 404);
        }

        if (
            $taiKhoan &&
            ! in_array($taiKhoan->vaiTro, ['admin', 'nhan_vien'], true) &&
            (int) $booking->user_id !== (int) $taiKhoan->maTaiKhoan
        ) {
            return response()->json([
                'status' => 0,
                'message' => 'Bạn không có quyền xác thực đơn đặt xe này.',
            ], 403);
        }

        if (in_array($booking->status, ['PAID', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED'], true)) {
            return response()->json([
                'status' => 1,
                'data' => $this->formatBookingPayload((int) $booking->id),
                'message' => 'Đơn đặt xe đã được xác nhận thanh toán.',
            ], 200);
        }

        if ($booking->status === 'CANCELLED') {
            return response()->json([
                'status' => 0,
                'message' => 'Đơn đặt xe đã bị hủy, không thể xác thực thanh toán.',
            ], 409);
        }

        $apiToken = (string) config('services.sepay.api_token');
        $accountNumber = (string) config('services.sepay.account_number', '6352083860228');

        if ($apiToken === '') {
            return response()->json([
                'status' => 0,
                'message' => 'Chưa cấu hình SEPAY_API_TOKEN trên hệ thống.',
            ], 500);
        }

        $sepayResponse = Http::withToken($apiToken)
            ->acceptJson()
            ->withoutVerifying()
            ->timeout(12)
            ->get('https://my.sepay.vn/userapi/transactions/list', [
                'account_number' => $accountNumber,
                'limit' => 50,
            ]);

        if (! $sepayResponse->successful()) {
            return response()->json([
                'status' => 0,
                'message' => 'Không thể kết nối tới lịch sử giao dịch ngân hàng (SePay). Vui lòng thử lại sau ít giây.',
            ], 502);
        }

        $transactions = $sepayResponse->json('transactions') ?? [];
        if (! is_array($transactions)) {
            $transactions = [];
        }

        $matchedSuccessTx = null;
        $matchedMismatchTx = null;

        foreach ($transactions as $tx) {
            $amountIn = (float) ($tx['amount_in'] ?? 0);
            if ($amountIn <= 0) {
                continue;
            }

            $txAcc = trim((string) ($tx['account_number'] ?? ''));
            if ($txAcc !== '' && $txAcc !== $accountNumber) {
                continue;
            }

            $rawContent = (string) ($tx['transaction_content'] ?? '') . ' ' . (string) ($tx['code'] ?? '');
            if (! $this->matchesBookingTransferCode($rawContent, $booking)) {
                continue;
            }

            $sepayTransKey = 'SEPAY_' . ($tx['id'] ?? ($tx['reference_number'] ?? ''));
            if ($sepayTransKey === 'SEPAY_') {
                continue;
            }

            $usedByOtherBooking = PaymentTransaction::where('bank_trans_id', $sepayTransKey)
                ->where('status', 'SUCCESS')
                ->where('booking_id', '!=', $booking->id)
                ->exists();

            if ($usedByOtherBooking) {
                continue;
            }

            if ($amountIn >= (float) $booking->total_amount) {
                $matchedSuccessTx = $tx;
                break;
            }

            if ($matchedMismatchTx === null) {
                $matchedMismatchTx = $tx;
            }
        }

        // 1. Tìm thấy giao dịch khớp mã chuyển khoản VÀ số tiền >= total_amount
        if ($matchedSuccessTx !== null) {
            $amountIn = (float) ($matchedSuccessTx['amount_in'] ?? 0);
            $sepayTransKey = 'SEPAY_' . ($matchedSuccessTx['id'] ?? $matchedSuccessTx['reference_number']);
            $content = (string) ($matchedSuccessTx['transaction_content'] ?? '');

            DB::transaction(function () use ($booking, $amountIn, $sepayTransKey, $content, $matchedSuccessTx) {
                $locked = Booking::where('id', $booking->id)->lockForUpdate()->first();
                if (! $locked) {
                    return;
                }

                Booking::where('id', $locked->id)->update([
                    'status' => 'PAID',
                ]);

                Xe::where('maXe', $locked->car_id)
                    ->where('tinhTrang', '!=', 'bao_tri')
                    ->update(['tinhTrang' => 'dang_thue']);

                PaymentTransaction::updateOrCreate(
                    ['bank_trans_id' => $sepayTransKey],
                    [
                        'booking_id' => $locked->id,
                        'amount' => $amountIn,
                        'trans_description' => $content,
                        'status' => 'SUCCESS',
                        'raw_payload' => $matchedSuccessTx,
                    ]
                );
            });

            return response()->json([
                'status' => 1,
                'data' => $this->formatBookingPayload((int) $booking->id),
                'message' => 'Xác thực đã thanh toán thành công! Hệ thống đã đối soát giao dịch chuyển khoản.',
            ], 200);
        }

        // 2. Tìm thấy giao dịch khớp mã nhưng số tiền chuyển vào nhỏ hơn total_amount
        if ($matchedMismatchTx !== null) {
            $amountIn = (float) ($matchedMismatchTx['amount_in'] ?? 0);
            $sepayTransKey = 'SEPAY_' . ($matchedMismatchTx['id'] ?? $matchedMismatchTx['reference_number']);
            $content = (string) ($matchedMismatchTx['transaction_content'] ?? '');

            DB::transaction(function () use ($booking, $amountIn, $sepayTransKey, $content, $matchedMismatchTx) {
                Booking::where('id', $booking->id)->update([
                    'status' => 'PAYMENT_MISMATCH',
                ]);

                PaymentTransaction::updateOrCreate(
                    ['bank_trans_id' => $sepayTransKey],
                    [
                        'booking_id' => $booking->id,
                        'amount' => $amountIn,
                        'trans_description' => $content,
                        'status' => 'PAYMENT_MISMATCH',
                        'raw_payload' => $matchedMismatchTx,
                    ]
                );
            });

            return response()->json([
                'status' => 0,
                'data' => $this->formatBookingPayload((int) $booking->id),
                'message' => sprintf(
                    'Hệ thống tìm thấy giao dịch %sđ nhưng nhỏ hơn số tiền cần thanh toán (%sđ).',
                    number_format($amountIn, 0, ',', '.'),
                    number_format((float) $booking->total_amount, 0, ',', '.')
                ),
            ], 422);
        }

        // 3. Chưa thấy giao dịch -> Kiểm tra xem đã quá thời gian 5 phút hay chưa
        if (
            $booking->status === 'EXPIRED' ||
            ($booking->status === 'PENDING_PAYMENT' && $booking->expires_at && now()->greaterThan($booking->expires_at))
        ) {
            DB::transaction(function () use ($booking) {
                Booking::where('id', $booking->id)->update(['status' => 'EXPIRED']);

                $hasOtherActive = Booking::where('car_id', $booking->car_id)
                    ->where('id', '!=', $booking->id)
                    ->whereIn('status', ['PAID', 'CONFIRMED', 'IN_PROGRESS'])
                    ->exists();

                if (! $hasOtherActive) {
                    Xe::where('maXe', $booking->car_id)
                        ->where('tinhTrang', 'dang_thue')
                        ->update(['tinhTrang' => 'san_sang']);
                }
            });

            return response()->json([
                'status' => 0,
                'data' => $this->formatBookingPayload((int) $booking->id),
                'message' => 'Đơn đặt xe đã hết hạn thanh toán (5 phút) và chưa ghi nhận được giao dịch chuyển khoản.',
            ], 409);
        }

        return response()->json([
            'status' => 0,
            'data' => $this->formatBookingPayload((int) $booking->id),
            'message' => sprintf(
                'Chưa tìm thấy giao dịch nội dung "%s" với số tiền từ %sđ trong lịch sử chuyển khoản. Nếu bạn vừa chuyển tiền, vui lòng đợi 5–10 giây rồi bấm xác thực lại.',
                $booking->transfer_code,
                number_format((float) $booking->total_amount, 0, ',', '.')
            ),
        ], 200);
    }

    public function webhook(Request $request)
    {
        $bankTransId = (string) (
            $request->bank_trans_id
            ?? $request->referenceCode
            ?? $request->tid
            ?? ($request->id ?? '')
        );

        $amount = (float) ($request->amount ?? $request->transferAmount ?? 0);
        $description = (string) (
            $request->trans_description
            ?? $request->content
            ?? $request->description
            ?? $request->transfer_code
            ?? ''
        );

        if ($bankTransId === '' || $amount <= 0) {
            return response()->json([
                'status' => 0,
                'message' => 'Dữ liệu giao dịch webhook không hợp lệ (thiếu bank_trans_id hoặc amount).',
            ], 422);
        }

        $rawPayload = [
            'bank_trans_id' => $bankTransId,
            'amount' => $amount,
            'trans_description' => $description,
            'booking_id' => $request->booking_id,
            'transfer_code' => $request->transfer_code,
        ];

        $result = DB::transaction(function () use ($bankTransId, $amount, $description, $request, $rawPayload) {
            $existingTx = PaymentTransaction::where('bank_trans_id', $bankTransId)->first();
            if ($existingTx) {
                $existingBooking = $existingTx->booking_id ? Booking::find($existingTx->booking_id) : null;

                return [
                    'code' => 200,
                    'body' => [
                        'status' => 1,
                        'data' => [
                            'transaction' => $existingTx,
                            'booking' => $existingBooking,
                        ],
                        'message' => 'Giao dịch đã được xử lý trước đó (Idempotent).',
                    ],
                ];
            }

            $booking = $this->resolveBooking($description, $request);

            if (! $booking) {
                $tx = PaymentTransaction::create([
                    'booking_id' => null,
                    'amount' => $amount,
                    'bank_trans_id' => $bankTransId,
                    'trans_description' => $description,
                    'status' => 'UNMATCHED',
                    'raw_payload' => $rawPayload,
                ]);

                return [
                    'code' => 400,
                    'body' => [
                        'status' => 0,
                        'data' => ['transaction' => $tx],
                        'message' => 'Không tìm thấy đơn đặt xe khớp với nội dung chuyển khoản.',
                    ],
                ];
            }

            if (
                $booking->status === 'EXPIRED' ||
                ($booking->status === 'PENDING_PAYMENT' && $booking->expires_at && now()->greaterThan($booking->expires_at)) ||
                (in_array($booking->status, ['PENDING_PAYMENT', 'PAYMENT_MISMATCH', 'PAID', 'CONFIRMED'], true) && $booking->end_date && now()->greaterThan($booking->end_date))
            ) {
                Booking::where('id', $booking->id)->update([
                    'status' => 'EXPIRED',
                    'ghi_chu' => $booking->ghi_chu ?: 'Đơn đã quá thời gian quy định nên tự động hết hạn.',
                ]);
                $booking = Booking::find($booking->id);

                $tx = PaymentTransaction::create([
                    'booking_id' => $booking->id,
                    'amount' => $amount,
                    'bank_trans_id' => $bankTransId,
                    'trans_description' => $description,
                    'status' => 'EXPIRED_BOOKING',
                    'raw_payload' => $rawPayload,
                ]);

                return [
                    'code' => 409,
                    'body' => [
                        'status' => 0,
                        'data' => [
                            'transaction' => $tx,
                            'booking' => $booking,
                        ],
                        'message' => 'Đơn đặt xe đã hết hạn thanh toán.',
                    ],
                ];
            }

            if ($amount < (float) $booking->total_amount) {
                Booking::where('id', $booking->id)->update(['status' => 'PAYMENT_MISMATCH']);
                $booking = Booking::find($booking->id);

                $tx = PaymentTransaction::create([
                    'booking_id' => $booking->id,
                    'amount' => $amount,
                    'bank_trans_id' => $bankTransId,
                    'trans_description' => $description,
                    'status' => 'PAYMENT_MISMATCH',
                    'raw_payload' => $rawPayload,
                ]);

                Log::warning('Cảnh báo Admin: Khách hàng chuyển sai số tiền đơn đặt xe.', [
                    'booking_id' => $booking->id,
                    'expected_amount' => $booking->total_amount,
                    'received_amount' => $amount,
                    'bank_trans_id' => $bankTransId,
                ]);

                return [
                    'code' => 422,
                    'body' => [
                        'status' => 0,
                        'data' => [
                            'transaction' => $tx,
                            'booking' => $booking,
                        ],
                        'message' => 'Số tiền chuyển khoản không khớp với tổng tiền đơn đặt xe (PAYMENT_MISMATCH).',
                    ],
                ];
            }

            Booking::where('id', $booking->id)->update(['status' => 'PAID']);
            Xe::where('maXe', $booking->car_id)->update(['tinhTrang' => 'dang_thue']);
            $booking = Booking::find($booking->id);

            $tx = PaymentTransaction::create([
                'booking_id' => $booking->id,
                'amount' => $amount,
                'bank_trans_id' => $bankTransId,
                'trans_description' => $description,
                'status' => 'SUCCESS',
                'raw_payload' => $rawPayload,
            ]);

            return [
                'code' => 200,
                'body' => [
                    'status' => 1,
                    'data' => [
                        'transaction' => $tx,
                        'booking' => $booking,
                    ],
                    'message' => 'Xác nhận thanh toán tự động thành công.',
                ],
            ];
        });

        return response()->json($result['body'], $result['code']);
    }

    private function matchesBookingTransferCode(string $rawContent, Booking $booking): bool
    {
        // Khớp mẫu THUEXE{id}, THUEXE_{id}, THUEXE {id}, THUEXE-{id} (có negative lookahead chống khớp nhầm THUEXE1 với THUEXE12)
        $pattern = '/THUEXE[\s._-]*0*' . preg_quote((string) $booking->id, '/') . '(?!\d)/i';
        if (preg_match($pattern, $rawContent) === 1) {
            return true;
        }

        $cleanCode = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $booking->transfer_code));
        $cleanContent = preg_replace('/[^A-Z0-9]/', '', strtoupper($rawContent));

        if ($cleanCode !== '' && preg_match('/' . preg_quote($cleanCode, '/') . '(?!\d)/i', $cleanContent) === 1) {
            return true;
        }

        return false;
    }

    private function resolveBooking(string $description, Request $request): ?Booking
    {
        if (! empty($request->booking_id)) {
            return Booking::where('id', (int) $request->booking_id)->lockForUpdate()->first();
        }

        if (! empty($request->transfer_code)) {
            $byCode = Booking::where('transfer_code', $request->transfer_code)->lockForUpdate()->first();
            if ($byCode) {
                return $byCode;
            }
        }

        if (preg_match('/THUEXE[\s._-]*(\d+)/i', $description, $matches)) {
            $byId = Booking::where('id', (int) $matches[1])->lockForUpdate()->first();
            if ($byId) {
                return $byId;
            }
        }

        $normalizedDesc = trim($description);
        if ($normalizedDesc !== '') {
            return Booking::where('transfer_code', $normalizedDesc)->lockForUpdate()->first();
        }

        return null;
    }

    private function formatBookingPayload(int $bookingId): ?array
    {
        $row = Booking::leftJoin('xes', 'bookings.car_id', '=', 'xes.maXe')
            ->where('bookings.id', $bookingId)
            ->select(
                'bookings.*',
                'xes.maXe as xe_maXe',
                'xes.tenXe as xe_tenXe',
                'xes.hangXe as xe_hangXe',
                'xes.bienSo as xe_bienSo',
                'xes.loaiXe as xe_loaiXe',
                'xes.giaThue as xe_giaThue',
                'xes.tinhTrang as xe_tinhTrang',
                'xes.hinhAnh as xe_hinhAnh'
            )
            ->first();

        if (! $row) {
            return null;
        }

        $bankCode = (string) config('services.sepay.bank_code', 'MBBank');
        $accountNumber = (string) config('services.sepay.account_number', '6352083860228');
        $accountName = (string) config('services.sepay.account_name', 'NGUYEN LE MINH TUAN');

        $amount = (int) round((float) $row->total_amount);
        $description = $row->transfer_code;

        $qrUrl = sprintf(
            'https://vietqr.app/img?bank=%s&acc=%s&template=compact&amount=%s&des=%s&showinfo=true&holder=%s',
            rawurlencode($bankCode),
            rawurlencode($accountNumber),
            rawurlencode((string) $amount),
            rawurlencode($description),
            rawurlencode($accountName)
        );

        $remainingSeconds = 0;
        if ($row->status === 'PENDING_PAYMENT' && $row->expires_at) {
            $remainingSeconds = max(0, (int) now()->diffInSeconds($row->expires_at, false));
        }

        return [
            'id' => $row->id,
            'booking_id' => $row->id,
            'user_id' => $row->user_id,
            'car_id' => $row->car_id,
            'start_date' => $row->start_date?->toISOString(),
            'end_date' => $row->end_date?->toISOString(),
            'options' => $row->options ?? [],
            'total_amount' => (float) $row->total_amount,
            'status' => $row->status,
            'is_paid' => in_array($row->status, ['PAID', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED'], true),
            'transfer_code' => $row->transfer_code,
            'expires_at' => $row->expires_at?->toISOString(),
            'remaining_seconds' => $remainingSeconds,
            'ghi_chu' => $row->ghi_chu,
            'vehicle' => $row->xe_maXe ? [
                'maXe' => 'MX' . str_pad((string) $row->xe_maXe, 3, '0', STR_PAD_LEFT),
                'tenXe' => $row->xe_tenXe,
                'hangXe' => $row->xe_hangXe,
                'bienSo' => $row->xe_bienSo,
                'loaiXe' => $row->xe_loaiXe,
                'giaThue' => $row->xe_giaThue,
                'tinhTrang' => $row->xe_tinhTrang,
                'hinhAnh' => $row->xe_hinhAnh,
            ] : null,
            'payment_info' => [
                'bank_code' => $bankCode,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'amount' => $amount,
                'description' => $description,
                'qr_url' => $qrUrl,
            ],
            'created_at' => $row->created_at?->toISOString(),
            'updated_at' => $row->updated_at?->toISOString(),
        ];
    }
}
