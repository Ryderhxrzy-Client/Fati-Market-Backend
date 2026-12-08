<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Transaction;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /**
     * Public buyer reviews feed + rating summary (Shopee-style social proof).
     * GET /api/reviews?rating=5&limit=30
     */
    public function index(Request $request)
    {
        $allRatings = Review::query()->pluck('rating');
        $total = $allRatings->count();
        $average = $total > 0 ? round($allRatings->avg(), 1) : 0.0;

        $breakdown = [];
        for ($star = 5; $star >= 1; $star--) {
            $breakdown[(string) $star] = $allRatings->filter(fn ($r) => (int) $r === $star)->count();
        }

        $query = Review::with(['reviewer.studentInfo', 'item.photos'])
            ->orderByDesc('created_at');

        if ($request->filled('rating')) {
            $rating = (int) $request->query('rating');
            if ($rating >= 1 && $rating <= 5) {
                $query->where('rating', $rating);
            }
        }

        $limit = min(max((int) $request->query('limit', 50), 1), 100);
        $reviews = $query->limit($limit)->get()->map(fn (Review $r) => self::present($r))->values();

        return response()->json([
            'message' => 'Reviews retrieved successfully',
            'summary' => [
                'average_rating' => $average,
                'total_reviews' => $total,
                'breakdown' => $breakdown,
            ],
            'data' => $reviews,
        ], 200);
    }

    /**
     * Leave a review and rating for a completed buyer transaction.
     * POST /api/transactions/{transaction_id}/review
     */
    public function store(Request $request, $transactionId)
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();

        $transaction = Transaction::with(['item.photos', 'review'])
            ->buyerOrders()
            ->where('transaction_id', $transactionId)
            ->first();

        if (!$transaction) {
            return response()->json(['message' => 'Transaction not found.'], 404);
        }

        if ($transaction->buyer_id !== $user->user_id) {
            return response()->json(['message' => 'Only the buyer of this order can leave a review.'], 403);
        }

        if ($transaction->status !== Transaction::STATUS_COMPLETED) {
            return response()->json(['message' => 'You can only review completed transactions.'], 422);
        }

        if ($transaction->review !== null) {
            return response()->json(['message' => 'You have already reviewed this transaction.'], 409);
        }

        $comment = isset($validated['comment']) ? trim($validated['comment']) : null;
        if ($comment === '') {
            $comment = null;
        }

        $review = Review::create([
            'transaction_id' => $transaction->transaction_id,
            'item_id' => $transaction->item_id,
            'reviewer_id' => $user->user_id,
            'seller_id' => $transaction->item?->seller_id ?? $transaction->seller_id,
            'rating' => (int) $validated['rating'],
            'comment' => $comment,
        ]);

        $review->load(['reviewer.studentInfo', 'item.photos']);

        return response()->json([
            'message' => 'Thank you for your review!',
            'data' => self::present($review),
        ], 201);
    }

    public static function present(Review $review): array
    {
        $reviewer = $review->relationLoaded('reviewer') ? $review->reviewer : null;
        $info = $reviewer?->relationLoaded('studentInfo') ? $reviewer->studentInfo : $reviewer?->studentInfo;
        $reviewerName = trim(($info?->first_name ?? '') . ' ' . ($info?->last_name ?? ''));
        if ($reviewerName === '') {
            $reviewerName = $reviewer?->email ?? 'Verified Buyer';
        }

        $item = $review->relationLoaded('item') ? $review->item : null;
        $itemPhoto = $item && $item->relationLoaded('photos')
            ? $item->photos->first()?->photo_url
            : null;

        return [
            'review_id' => $review->review_id,
            'transaction_id' => $review->transaction_id,
            'item_id' => $review->item_id,
            'item_title' => $item?->title ?? "Item #{$review->item_id}",
            'item_photo' => $itemPhoto,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'reviewer_id' => $review->reviewer_id,
            'reviewer_name' => $reviewerName,
            'reviewer_photo' => $info?->profile_picture,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }
}
