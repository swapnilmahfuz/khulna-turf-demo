<?php

namespace App\Services\Online;

/** What the server needs from a payment gateway. A callback is never trusted: the money is confirmed only by asking the gateway. */
interface PaymentGateway
{
    public function name(): string;

    public function configured(): bool;

    /**
     * Start a payment. Returns where to send the customer.
     *
     * @param  array{tran_id:string,amount:int,name:string,mobile:string,success_url:string,fail_url:string,cancel_url:string,ipn_url:string,token:string}  $p
     * @return array{session_key:?string,redirect_url:string}
     */
    public function init(array $p): array;

    /**
     * Ask the gateway whether this transaction really was paid.
     *
     * @param  array<string,mixed>  $callback  what the gateway sent to us (never trusted by itself); the service adds 'session_key' = the payment id we stored
     * @return array{valid:bool,amount:int,tran_id:?string,val_id:?string,bank_tran_id:?string,card_type:?string,message:string}
     */
    public function validate(array $callback, string $tranId): array;

    /**
     * Ask only "was this payment completed?" (never starts or finishes one). Used by the minute job to find payments whose customer never came back
     * to our site. Null when the gateway cannot be asked this way or the payment is not completed.
     *
     * @return array{valid:bool,amount:int,tran_id:?string,val_id:?string,bank_tran_id:?string,card_type:?string,message:string}|null
     */
    public function lookup(string $sessionKey, string $tranId): ?array;
}
