<?php
declare(strict_types=1);
namespace App\Billing;
final class InvoiceBalance
{
    public static function paid(string $alias='i'):string
    {
        if(!preg_match('/^[a-z]+$/D',$alias))throw new \LogicException('Invalid internal alias.');return "(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=$alias.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=$alias.id AND r.reversed_at IS NULL),0))";
    }
}
