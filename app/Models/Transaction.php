<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    /**
     * Buyer order lifecycle.
     *
     * PENDING_PAYMENT         - checkout created, item held, nothing paid yet.
     * PAYMENT_PROOF_SUBMITTED - buyer uploaded a GCash proof, awaiting Admin.
     * PAYMENT_VERIFIED        - Admin accepted the payment, or the bill was
     *                           fully covered by points.
     * RESERVED                - payment settled, item held for the buyer.
     * READY_FOR_PICKUP        - Admin has the item staged for handover.
     * COMPLETED               - paid and physically handed to the buyer. Only
     *                           Admin sets this, and only here are reward
     *                           points credited.
     * CANCELLED / REJECTED    - terminal; any points taken are given back.
     */
    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_PAYMENT_PROOF_SUBMITTED = 'payment_proof_submitted';
    public const STATUS_PAYMENT_VERIFIED = 'payment_verified';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_OVERDUE = 'overdue';

    public const ALL_STATUSES = [
        self::STATUS_PENDING_PAYMENT,
        self::STATUS_PAYMENT_PROOF_SUBMITTED,
        self::STATUS_PAYMENT_VERIFIED,
        self::STATUS_RESERVED,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_OVERDUE,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_REJECTED,
    ];

    /** States in which the item is still held for this buyer. */
    public const OPEN_STATUSES = [
        self::STATUS_PENDING_PAYMENT,
        self::STATUS_PAYMENT_PROOF_SUBMITTED,
        self::STATUS_PAYMENT_VERIFIED,
        self::STATUS_RESERVED,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_OVERDUE,
    ];

    public const PAYMENT_UNPAID = 'unpaid';
    /** Legacy value some rows carry; treated as fully paid. */
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_PARTIALLY_PAID = 'partially_paid';
    public const PAYMENT_PROOF_SUBMITTED = 'proof_submitted';
    public const PAYMENT_VERIFIED = 'verified';
    public const PAYMENT_REJECTED = 'rejected';

    public const REFUND_PENDING = 'pending';
    public const REFUND_PROCESSING = 'processing';
    public const REFUND_COMPLETED = 'completed';
    public const REFUND_FAILED = 'failed';

    public const PICKUP_NOT_READY = 'not_ready';
    public const PICKUP_READY = 'ready';
    public const PICKUP_PICKED_UP = 'picked_up';

    /** Cash and GCash both settle in person; POINTS_FULL owes nothing; PAYMONGO is online sandbox checkout. */
    public const METHOD_CASH = 'cash';
    public const METHOD_GCASH = 'gcash';
    public const METHOD_POINTS_FULL = 'points_full';
    public const METHOD_PAYMONGO = 'paymongo';

    protected $primaryKey = 'transaction_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $table = 'transactions';

    /**
     * The legacy table had only `transaction_date`; created_at/updated_at were
     * added by migration, so Eloquent timestamps are enabled again.
     */
    public $timestamps = true;

    protected $fillable = [
        'item_id',
        'buyer_id',
        'seller_id',
        'subtotal',
        'points_used',
        'points_discount_amount',
        'amount_due',
        'downpayment_amount',
        'remaining_balance',
        'downpayment_status',
        'downpayment_proof',
        'downpayment_verified_at',
        'reward_points_earned',
        'payment_method',
        'payment_proof',
        'payment_reference',
        'paymongo_checkout_session_id',
        'paymongo_event_id',
        'paymongo_payment_id',
        'refund_status',
        'refund_amount',
        'refund_reason',
        'refund_reference',
        'refunded_at',
        'payment_proof_submitted_at',
        'payment_status',
        'payment_verified_at',
        'payment_verified_by',
        'handover_photo',
        'pickup_status',
        'pickup_date',
        'reserved_until',
        'status',
        'completed_at',
        'completed_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'is_seller_payout',
        'transaction_date',
    ];

    protected $casts = [
        'item_id' => 'integer',
        'buyer_id' => 'integer',
        'seller_id' => 'integer',
        'points_used' => 'integer',
        'reward_points_earned' => 'integer',
        'payment_verified_by' => 'integer',
        'completed_by' => 'integer',
        'cancelled_by' => 'integer',
        'is_seller_payout' => 'boolean',
        'subtotal' => 'decimal:2',
        'points_discount_amount' => 'decimal:2',
        'amount_due' => 'decimal:2',
        'downpayment_amount' => 'decimal:2',
        'remaining_balance' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'downpayment_verified_at' => 'datetime',
        'pickup_date' => 'date',
        'transaction_date' => 'datetime',
        'payment_proof_submitted_at' => 'datetime',
        'payment_verified_at' => 'datetime',
        'reserved_until' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    // ── Money accessors ──────────────────────────────────────────────────

    public function subtotalMoney(): Money
    {
        return Money::fromPesos($this->subtotal);
    }

    public function discountMoney(): Money
    {
        return Money::fromPesos($this->points_discount_amount);
    }

    public function amountDueMoney(): Money
    {
        return Money::fromPesos($this->amount_due);
    }

    public function downpaymentAmountMoney(): Money
    {
        return Money::fromPesos($this->downpayment_amount ?? 0);
    }

    public function remainingBalanceMoney(): Money
    {
        return Money::fromPesos($this->remaining_balance ?? 0);
    }

    // ── Predicates ───────────────────────────────────────────────────────

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
            self::STATUS_REJECTED,
        ], true);
    }

    /** A bill fully covered by points needs no cash and no GCash proof. */
    public function isFullPointsCheckout(): bool
    {
        return $this->amountDueMoney()->isZero();
    }

    /**
     * Whether the buyer has paid any funds (either downpayment or full payment).
     */
    public function hasPaid(): bool
    {
        return in_array($this->payment_status, [self::PAYMENT_VERIFIED, self::PAYMENT_PARTIALLY_PAID, 'paid', 'verified'], true)
            || in_array($this->downpayment_status, ['verified', 'paid'], true)
            || (($this->downpayment_amount !== null && (float) $this->downpayment_amount > 0)
                && in_array($this->downpayment_status, ['verified', 'paid'], true))
            || (in_array($this->payment_method, [self::METHOD_GCASH, self::METHOD_PAYMONGO], true)
                && in_array($this->payment_status, [self::PAYMENT_VERIFIED, 'paid', 'verified'], true));
    }

    public function hasRefund(): bool
    {
        return !empty($this->refund_status) && $this->refund_status !== 'none';
    }

    public function isRefundProcessing(): bool
    {
        return in_array($this->refund_status, [self::REFUND_PENDING, self::REFUND_PROCESSING], true);
    }

    public function isRefundCompleted(): bool
    {
        return $this->refund_status === self::REFUND_COMPLETED;
    }

    public function isRefundFailed(): bool
    {
        return $this->refund_status === self::REFUND_FAILED;
    }

    public function isPaymongo(): bool
    {
        return $this->payment_method === self::METHOD_PAYMONGO
            || (!empty($this->paymongo_payment_id));
    }

    public function getRefundableAmount(): float
    {
        if ($this->refund_amount !== null && (float) $this->refund_amount > 0) {
            return (float) $this->refund_amount;
        }

        if ($this->downpayment_amount !== null && (float) $this->downpayment_amount > 0 && (float) $this->remaining_balance > 0) {
            return (float) $this->downpayment_amount;
        }

        return (float) $this->amount_due;
    }

    /**
     * Whether the buyer may still switch between cash and GCash.
     *
     * Only before anything has happened to the payment. Once a receipt is up,
     * or Admin has approved a pay-at-the-store order, the method is what Admin
     * is acting on.
     */
    public function canChangePaymentMethod(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT
            && $this->payment_status === self::PAYMENT_UNPAID
            && in_array($this->payment_method, [self::METHOD_CASH, self::METHOD_GCASH, self::METHOD_PAYMONGO], true);
    }

    public function hasExpired(): bool
    {
        return $this->reserved_until !== null
            && $this->status === self::STATUS_PENDING_PAYMENT
            && $this->reserved_until->isPast();
    }

    // ── Scopes ───────────────────────────────────────────────────────────

    /**
     * Buyer orders only.
     *
     * The old "Send Points & Finalize" flow wrote seller payouts into this same
     * table. Those rows are flagged and must never appear as buyer orders.
     */
    public function scopeBuyerOrders(Builder $query): Builder
    {
        return $query->where('is_seller_payout', false);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    // ── Relationships ────────────────────────────────────────────────────

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id', 'item_id');
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id', 'user_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id', 'user_id');
    }

    public function ledgerEntries()
    {
        return $this->hasMany(Point::class, 'transaction_id', 'transaction_id');
    }

    public function review()
    {
        return $this->hasOne(Review::class, 'transaction_id', 'transaction_id');
    }
}
