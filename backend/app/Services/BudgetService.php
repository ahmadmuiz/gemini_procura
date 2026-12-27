<?php

namespace App\Services;

use App\Models\Budget;
use Illuminate\Validation\ValidationException;

/**
 * Budget / RKAP Control Service.
 * Enforces real-time budget availability, encumbrance (commitment on PR/PO), and realization (on Invoice).
 */
class BudgetService
{
    public function assertSufficientBudget(Budget $budget, float $amount): void
    {
        if ($budget->status !== 'ACTIVE') {
            throw ValidationException::withMessages([
                'budget_id' => ["Anggaran {$budget->budget_code} tidak dalam status ACTIVE (status saat ini: {$budget->status})."],
            ]);
        }

        $available = $budget->available_amount;
        if ($amount > $available) {
            $formattedNeeded = number_format($amount, 0, ',', '.');
            $formattedAvail = number_format($available, 0, ',', '.');
            throw ValidationException::withMessages([
                'budget_id' => [
                    "Pagu anggaran tidak mencukupi pada {$budget->budget_code}. Dibutuhkan Rp {$formattedNeeded}, tersedia Rp {$formattedAvail}.",
                ],
            ]);
        }
    }

    /**
     * Reserve/encumber budget when FPBJ is approved and Oracle PR is created.
     */
    public function encumber(Budget $budget, float $amount): Budget
    {
        $this->assertSufficientBudget($budget, $amount);
        $budget->committed_amount = round((float) $budget->committed_amount + $amount, 2);
        $budget->save();

        return $budget->refresh();
    }

    /**
     * Move amount from committed (encumbrance) to realized when Invoice is posted to Oracle AP / Paid.
     */
    public function realize(Budget $budget, float $amount): Budget
    {
        $releaseCommit = min((float) $budget->committed_amount, $amount);
        $budget->committed_amount = round((float) $budget->committed_amount - $releaseCommit, 2);
        $budget->realized_amount = round((float) $budget->realized_amount + $amount, 2);
        $budget->save();

        return $budget->refresh();
    }
}
