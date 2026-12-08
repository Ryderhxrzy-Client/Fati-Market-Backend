<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\StudentInformation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptAndReviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeStudent(string $email, string $first, string $last): User
    {
        $user = User::create([
            'email' => $email,
            'password' => bcrypt('Password1!'),
            'role' => 'student',
            'is_active' => true,
            'wallet_points' => 0,
        ]);

        StudentInformation::create([
            'user_id' => $user->user_id,
            'first_name' => $first,
            'last_name' => $last,
        ]);

        return $user;
    }

    private function makeTransaction(User $buyer, User $seller, string $status = Transaction::STATUS_COMPLETED): Transaction
    {
        $category = Category::create(['name' => 'Books']);
        $item = Item::create([
            'seller_id' => $seller->user_id,
            'category_id' => $category->category_id,
            'title' => 'Anatomy Textbook',
            'description' => 'Clean copy',
            'status' => Item::STATUS_SOLD,
            'seller_asking_price' => 200,
            'acquisition_price' => 200,
            'public_price' => 250,
            'price_points' => 200,
            'markup_points' => 250,
        ]);

        return Transaction::create([
            'item_id' => $item->item_id,
            'buyer_id' => $buyer->user_id,
            'seller_id' => $seller->user_id,
            'subtotal' => 250,
            'points_used' => 0,
            'points_discount_amount' => 0,
            'amount_due' => 250,
            'payment_method' => Transaction::METHOD_CASH,
            'payment_status' => Transaction::PAYMENT_VERIFIED,
            'pickup_status' => Transaction::PICKUP_PICKED_UP,
            'status' => $status,
            'is_seller_payout' => false,
            'payment_verified_at' => now(),
            'completed_at' => $status === Transaction::STATUS_COMPLETED ? now() : null,
            'transaction_date' => now(),
        ]);
    }

    public function test_receipt_includes_both_buyer_and_original_seller_names(): void
    {
        $buyer = $this->makeStudent('buyer@student.fatima.edu.ph', 'Juan', 'Dela Cruz');
        $seller = $this->makeStudent('seller@student.fatima.edu.ph', 'Maria', 'Santos');
        $tx = $this->makeTransaction($buyer, $seller);

        $response = $this->actingAs($buyer, 'sanctum')
            ->getJson("/api/transactions/{$tx->transaction_id}/receipt");

        $response->assertOk()
            ->assertJsonPath('data.buyer.name', 'Juan Dela Cruz')
            ->assertJsonPath('data.buyer.email', 'buyer@student.fatima.edu.ph')
            ->assertJsonPath('data.seller.name', 'Maria Santos')
            ->assertJsonPath('data.seller.email', 'seller@student.fatima.edu.ph');
    }

    public function test_buyer_can_submit_review_after_completed_transaction_and_browse_public_reviews(): void
    {
        $buyer = $this->makeStudent('buyer2@student.fatima.edu.ph', 'Ana', 'Reyes');
        $seller = $this->makeStudent('seller2@student.fatima.edu.ph', 'Pedro', 'Cruz');
        $tx = $this->makeTransaction($buyer, $seller, Transaction::STATUS_COMPLETED);

        $create = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/transactions/{$tx->transaction_id}/review", [
                'rating' => 5,
                'comment' => 'Maayos ang libro at mabilis ang pickup sa Ofelia Store!',
            ]);

        $create->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.reviewer_name', 'Ana Reyes')
            ->assertJsonPath('data.item_title', 'Anatomy Textbook');

        // Duplicate review is blocked
        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/transactions/{$tx->transaction_id}/review", ['rating' => 4])
            ->assertStatus(409);

        // Order list now returns the review and can_review = false
        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/transactions')
            ->assertOk()
            ->assertJsonPath('data.0.can_review', false)
            ->assertJsonPath('data.0.review.rating', 5);

        // Public reviews feed returns summary + list
        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('summary.total_reviews', 1)
            ->assertJsonPath('summary.average_rating', 5)
            ->assertJsonPath('summary.breakdown.5', 1)
            ->assertJsonPath('data.0.comment', 'Maayos ang libro at mabilis ang pickup sa Ofelia Store!');
    }

    public function test_review_is_blocked_for_incomplete_order_or_non_buyer(): void
    {
        $buyer = $this->makeStudent('buyer3@student.fatima.edu.ph', 'Leo', 'Mendoza');
        $other = $this->makeStudent('other@student.fatima.edu.ph', 'Other', 'Student');
        $seller = $this->makeStudent('seller3@student.fatima.edu.ph', 'Clara', 'Lim');

        $pendingTx = $this->makeTransaction($buyer, $seller, Transaction::STATUS_RESERVED);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/transactions/{$pendingTx->transaction_id}/review", ['rating' => 5])
            ->assertStatus(422);

        $completedTx = $this->makeTransaction($buyer, $seller, Transaction::STATUS_COMPLETED);

        $this->actingAs($other, 'sanctum')
            ->postJson("/api/transactions/{$completedTx->transaction_id}/review", ['rating' => 5])
            ->assertStatus(403);
    }
}
