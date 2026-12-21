<?php

namespace App\Http\Controllers;

use App\Services\Ticket\DiscountProofs;
use Illuminate\Http\Request;

/** Ảnh thẻ học sinh, sinh viên / căn cước khách lưu sẵn trong tài khoản để dùng lại khi đặt vé ưu đãi. */
class DiscountProofController extends Controller
{
    public function show(Request $request, DiscountProofs $proofs)
    {
        abort_unless($request->user()->discount_proof_path, 404);

        return $proofs->response($request->user()->discount_proof_path);
    }

    public function store(Request $request, DiscountProofs $proofs)
    {
        $request->validate([
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.DiscountProofs::MAX_KB, 'dimensions:min_width=300,min_height=300'],
            'proof_consent' => ['accepted'],
        ], [
            'proof.required' => 'Hãy chọn ảnh thẻ học sinh, sinh viên hoặc căn cước.',
            'proof.image' => 'Ảnh giấy tờ phải là tệp ảnh (JPG hoặc PNG).',
            'proof.mimes' => 'Ảnh giấy tờ phải là tệp JPG, PNG hoặc WEBP.',
            'proof.max' => 'Ảnh giấy tờ tối đa 5 MB.',
            'proof.dimensions' => 'Ảnh giấy tờ quá nhỏ, không đọc được. Hãy chụp rõ, ảnh tối thiểu 300×300 điểm ảnh.',
            'proof_consent.accepted' => 'Hãy đánh dấu đồng ý cho rạp xem ảnh giấy tờ.',
        ]);
        $user = $request->user();
        $proofs->delete($user->discount_proof_path);
        $user->forceFill([
            'discount_proof_path' => $proofs->storeForUser($request->file('proof'), $user->id),
            'discount_proof_uploaded_at' => now(),
        ])->save();

        return redirect()->route('profile')->with('success', 'Đã lưu ảnh giấy tờ vào tài khoản.');
    }

    public function destroy(Request $request, DiscountProofs $proofs)
    {
        $user = $request->user();
        $proofs->delete($user->discount_proof_path);
        $user->forceFill(['discount_proof_path' => null, 'discount_proof_uploaded_at' => null])->save();

        return redirect()->route('profile')->with('success', 'Đã xóa ảnh giấy tờ khỏi tài khoản.');
    }
}
