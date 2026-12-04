<?php

namespace App\Services\Finance;

use App\Exceptions\BookingException;
use App\Exceptions\PinLockedException;
use App\Exceptions\PinNotSetException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\Booking\Money;
use App\Services\PermissionService;
use App\Services\VoidPin;
use App\Support\BusinessClock;
use App\Support\Capabilities;
use Illuminate\Support\Facades\DB;

/** Expenses (PRD §3.14). A refund is never an expense. Voiding an expense: the Owner directly, Staff with the void PIN. */
class ExpenseService
{
    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions, private VoidPin $pin) {}

    /** @param array{category_id:int|string,description:string,amount:int|string,method:string,reference?:?string,date?:?string} $in */
    public function add(User $user, array $in): int
    {
        abort_unless($this->permissions->can($user, 'expense.add'), 403);
        $turf = Turf::main();
        $category = DB::table('expense_categories')->where(['id' => (int) ($in['category_id'] ?? 0), 'turf_id' => $turf->id])->first();
        if ($category === null) {
            throw BookingException::invalid('Choose a category.');
        }
        $description = trim((string) ($in['description'] ?? ''));
        if ($description === '' || mb_strlen($description) > 255) {
            throw BookingException::invalid('Write what the money was spent on (up to 255 characters).');
        }
        $amount = $in['amount'] ?? null;
        $amount = is_int($amount) ? $amount : ((is_string($amount) && preg_match('/^\d{1,9}$/', trim($amount))) ? (int) trim($amount) : 0);
        if ($amount < 1) {
            throw BookingException::paymentInvalid('The amount must be a whole number of taka, at least ৳1.');
        }
        $reference = Money::checkMethod((string) ($in['method'] ?? ''), $in['reference'] ?? null);
        $date = (string) ($in['date'] ?? '') ?: $this->clock->today();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            throw BookingException::invalid('Choose a valid date.');
        }
        if ($date > $this->clock->today()) {
            throw BookingException::invalid('An expense cannot be dated in the future.');
        }
        // today keeps the real time; an earlier day is recorded at noon of that day
        $spentAt = $date === $this->clock->today() ? $this->clock->now()->format('Y-m-d H:i:s') : $date.' 12:00:00';

        return DB::transaction(function () use ($user, $turf, $category, $description, $amount, $in, $reference, $spentAt) {
            $id = DB::table('expenses')->insertGetId(['turf_id' => $turf->id, 'category_id' => $category->id, 'description' => $description, 'amount' => $amount, 'method' => $in['method'], 'spent_at' => $spentAt, 'reference' => $reference, 'entered_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('expense.add', ['expense', $id], null, ['amount' => $amount, 'method' => $in['method'], 'category' => $category->name], $user);

            return $id;
        }, 3);
    }

    public function void(User $user, int $id, string $reason, ?string $pin = null): void
    {
        abort_unless($this->permissions->can($user, 'expense.void'), 403);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw BookingException::invalid('Write why this expense is voided (up to 255 characters).');
        }
        if (Capabilities::needsPin($user->role, 'expense.void')) {
            try {
                if ($pin === null || ! $this->pin->verify($user, $pin)) {
                    throw BookingException::pinInvalid();
                }
            } catch (PinLockedException $e) {
                throw BookingException::pinLocked($e->until->format('g:i a'));
            } catch (PinNotSetException) {
                throw BookingException::pinNotSet();
            }
        }
        DB::transaction(function () use ($user, $id, $reason) {
            $e = DB::table('expenses')->where('id', $id)->lockForUpdate()->first();
            abort_if($e === null, 404);
            if ($e->voided_at !== null) {
                throw BookingException::invalid('This expense is already voided.');
            }
            DB::table('expenses')->where('id', $id)->update(['voided_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'voided_by' => $user->id, 'updated_at' => now()]);
            $this->audit->record('expense.void', ['expense', $id], ['amount' => $e->amount], ['reason' => $reason], $user);
        }, 3);
    }
}
