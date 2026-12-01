<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** A business-rule refusal with a stable code (docs/07): shown as a form error on pages, as {"error":{"code","message"}} on the JSON API. */
class BookingException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function slotTaken(): self
    {
        return new self('SLOT_TAKEN', 'This slot is not available (booked, held by someone else, or blocked).', 409);
    }

    public static function pastSlot(): self
    {
        return new self('PAST_SLOT', 'This slot has already ended.', 422);
    }

    public static function beyondLimit(int $days): self
    {
        return new self('BEYOND_LIMIT', "Staff can book up to {$days} days ahead.", 403);
    }

    public static function holdExpired(): self
    {
        return new self('HOLD_EXPIRED', 'Your hold has expired or is not yours. Please pick the slot again.', 409);
    }

    public static function totalNotPositive(): self
    {
        return new self('TOTAL_NOT_POSITIVE', 'After the discount the total must be more than ৳0.', 422);
    }

    public static function paymentInvalid(string $why = 'The payment must be more than ৳0 and not more than the total.'): self
    {
        return new self('PAYMENT_INVALID', $why, 422);
    }

    public static function exceedsDue(int $due): self
    {
        return new self('EXCEEDS_DUE', "The payment is more than the due amount (৳{$due}).", 422);
    }

    public static function referenceRequired(): self
    {
        return new self('REFERENCE_REQUIRED', 'Enter the reference (transaction id) for this payment method.', 422);
    }

    public static function refundExceedsPaid(int $paid): self
    {
        return new self('REFUND_EXCEEDS_PAID', "A refund can be ৳1 up to the amount paid (৳{$paid}).", 422);
    }

    public static function notFullyPaid(int $due): self
    {
        return new self('NOT_FULLY_PAID', "Collect ৳{$due} first. Entry needs the booking to be fully paid.", 422);
    }

    public static function alreadyEntered(): self
    {
        return new self('ALREADY_ENTERED', 'Entry was already authorized for this booking.', 409);
    }

    public static function voided(): self
    {
        return new self('BOOKING_VOIDED', 'This booking is voided.', 409);
    }

    public static function pinInvalid(): self
    {
        return new self('PIN_INVALID', 'The void PIN is wrong.', 403);
    }

    public static function pinLocked(string $until): self
    {
        return new self('PIN_LOCKED', "Too many wrong PIN tries. Try again after {$until}.", 403);
    }

    public static function pinNotSet(): self
    {
        return new self('PIN_NOT_SET', 'The Owner has not set the void PIN yet (Settings).', 403);
    }

    /** @param  array<int,string>  $names */
    public static function outOfStock(array $names): self
    {
        return new self('OUT_OF_STOCK', 'Not enough stock for: '.implode(', ', $names).'.', 409);
    }

    public static function futureDate(): self
    {
        return new self('FUTURE_DATE', 'You cannot record cash for a future date.', 422);
    }

    public static function dateOutOfRange(int $days): self
    {
        return new self('DATE_OUT_OF_RANGE', "Slots can be viewed from today up to {$days} days ahead.", 422);
    }

    public static function invalid(string $message): self
    {
        return new self('INVALID', $message, 422);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['error' => ['code' => $this->errorCode, 'message' => $this->getMessage()]], $this->status);
        }

        return back()->withInput()->withErrors(['booking' => $this->getMessage()]);
    }

    public function report(): bool
    {
        return false;   // expected business refusals are not server errors
    }
}
