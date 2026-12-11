<?php

namespace App\Services\HDental;

use App\Accounting\AccountingEventCatalog;
use App\Models\AccountingJournal;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Models\Transaction;
use App\Models\TransactionAccount;
use App\Models\TransactionHistory;
use Illuminate\Support\Facades\Auth;

/**
 * Accounting entries written by the H Dental features (invoice corrections, money given back,
 * cancellations) next to the NexoPOS journals.
 */
class HDentalAccounting
{
    public function __construct( protected AccountingEventCatalog $catalog )
    {
        // ...
    }

    /**
     * True when the sale was posted to the accounting (rules configured).
     */
    public function saleIsPosted( Order $order ): bool
    {
        return AccountingJournal::where( 'source_type', Order::class )
            ->where( 'source_id', (string) $order->id )
            ->where( 'event', AccountingEventCatalog::ORDER_FINALIZED )
            ->where( 'status', AccountingJournal::STATUS_POSTED )
            ->exists();
    }

    /**
     * @return array{0: TransactionAccount, 1: string}|null account and effect of money coming in with that payment type
     */
    public function paymentAccount( string $identifier ): ?array
    {
        $paymentType = PaymentType::where( 'identifier', $identifier )->first();

        if ( $paymentType?->accounting_account_id ) {
            $account = TransactionAccount::find( $paymentType->accounting_account_id );

            return $account ? [ $account, $paymentType->accounting_incoming_effect ?? 'increase' ] : null;
        }

        [ $systemIdentifier, $effect ] = match ( $identifier ) {
            OrderPayment::PAYMENT_CASH => [ 'cash', 'increase' ],
            OrderPayment::PAYMENT_BANK => [ 'bank', 'increase' ],
            OrderPayment::PAYMENT_ACCOUNT => [ 'customer_deposits', 'decrease' ],
            default => [ 'payment_clearing', 'increase' ],
        };

        $account = TransactionAccount::where( 'system_identifier', $systemIdentifier )->first();

        return $account ? [ $account, $effect ] : null;
    }

    public function operation( TransactionAccount $account, string $effect ): string
    {
        return $this->catalog->operation( $account->category_identifier, $effect );
    }

    /**
     * Posts a journal made of signed amounts per account and effect: a negative amount is posted in the
     * opposite direction. Nothing is posted when the entries do not balance.
     *
     * @param array<int, array{0: TransactionAccount, 1: string, 2: float}> $entries account, effect, signed amount
     */
    public function post( string $sourceType, int $sourceId, string $event, string $name, Order $order, array $entries, ?int $ruleId = null ): ?AccountingJournal
    {
        /**
         * Net debit per account (a debit and a credit on the same account cancel out).
         */
        $net = [];
        $accounts = [];

        foreach ( $entries as [ $account, $effect, $amount ] ) {
            $sign = $this->operation( $account, $effect ) === TransactionHistory::OPERATION_DEBIT ? 1 : -1;
            $net[ $account->id ] = ( $net[ $account->id ] ?? 0 ) + $sign * $amount;
            $accounts[ $account->id ] = $account;
        }

        $lines = [];

        foreach ( $net as $accountId => $value ) {
            if ( abs( $value ) >= 0.00001 ) {
                $lines[] = [ $accounts[ $accountId ], $value > 0 ? TransactionHistory::OPERATION_DEBIT : TransactionHistory::OPERATION_CREDIT, abs( $value ) ];
            }
        }

        $debits = collect( $lines )->filter( fn( $line ) => $line[ 1 ] === TransactionHistory::OPERATION_DEBIT )->sum( fn( $line ) => $line[ 2 ] );
        $credits = collect( $lines )->filter( fn( $line ) => $line[ 1 ] === TransactionHistory::OPERATION_CREDIT )->sum( fn( $line ) => $line[ 2 ] );

        if ( count( $lines ) < 2 || abs( $debits - $credits ) > 0.01 ) {
            return null;
        }

        $journal = AccountingJournal::create( [
            'source_type' => $sourceType,
            'source_id' => (string) $sourceId,
            'event' => $event,
            'rule_id' => $ruleId,
            'name' => $name,
            'status' => AccountingJournal::STATUS_POSTED,
            'author_id' => Auth::id() ?: $order->author_id,
            'posted_at' => ns()->date->toDateTimeString(),
        ] );

        foreach ( $lines as [ $account, $operation, $value ] ) {
            TransactionHistory::create( [
                'journal_id' => $journal->id,
                'rule_id' => $ruleId,
                'operation' => $operation,
                'transaction_account_id' => $account->id,
                'order_id' => $order->id,
                'name' => $name,
                'type' => Transaction::TYPE_INDIRECT,
                'status' => TransactionHistory::STATUS_ACTIVE,
                'value' => round( $value, 5 ),
                'trigger_date' => $journal->posted_at,
                'author_id' => $journal->author_id,
            ] );
        }

        return $journal;
    }
}
