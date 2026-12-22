<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountTransferController;
use App\Http\Controllers\Admin\SubscriptionAdminController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ConceptController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CoupleController;
use App\Http\Controllers\CreditCardStatementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\FinancialProjectController;
use App\Http\Controllers\McpTokenController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RecurringTransactionController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::post('/system/deploy-hook', DeployController::class)
    ->middleware('throttle:10,1')
    ->name('system.deploy-hook');


Route::get('/', function () {
    return view('welcome');
});

Route::view('/termos', 'legal.terms')->name('legal.terms');
Route::view('/privacidade', 'legal.privacy')->name('legal.privacy');

Route::get('/conceito', [ConceptController::class, 'index'])->name('concept.index');

Route::get('/contato', [ContactController::class, 'show'])->name('contact.show');
Route::post('/contato', [ContactController::class, 'send'])
    ->middleware('throttle:5,1')
    ->name('contact.send');

Route::middleware(['auth', 'has-couple', 'couple-billing'])->group(function () {
    Route::post('/onboarding/dismiss', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
    Route::post('/onboarding/restart', [OnboardingController::class, 'restart'])->name('onboarding.restart');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/relatorios', [ReportController::class, 'index'])->name('reports.index');

    Route::get('/couple/conexoes-ia', [McpTokenController::class, 'index'])->name('mcp-tokens.index');
    Route::post('/couple/conexoes-ia', [McpTokenController::class, 'store'])
        ->middleware('throttle:10,60')
        ->name('mcp-tokens.store');
    Route::delete('/couple/conexoes-ia/{mcpToken}', [McpTokenController::class, 'destroy'])->name('mcp-tokens.destroy');

    Route::get('/cofrinhos/quote', [FinancialProjectController::class, 'getQuote'])
        ->name('cofrinhos.quote');
    Route::resource('cofrinhos', FinancialProjectController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy']);
    Route::post('/cofrinhos/{cofrinho}/juros', [FinancialProjectController::class, 'storeInterest'])
        ->name('cofrinhos.interest.store');
    Route::delete('/cofrinhos/juros/{entry}', [FinancialProjectController::class, 'destroyInterest'])
        ->name('cofrinhos.interest.destroy');
    Route::post('/cofrinhos/{cofrinho}/asset-aporte', [FinancialProjectController::class, 'storeAssetAporte'])
        ->name('cofrinhos.asset-aporte.store');
    Route::post('/cofrinhos/{cofrinho}/asset-venda', [FinancialProjectController::class, 'storeAssetSale'])
        ->name('cofrinhos.asset-sale.store');
    Route::patch('/cofrinhos/{cofrinho}/toggle-active', [FinancialProjectController::class, 'toggleActive'])
        ->name('cofrinhos.toggle-active');

    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::patch('/categories/{category}/toggle-active', [CategoryController::class, 'toggleActive'])->name('categories.toggle-active');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('/transactions/credit-limit-precheck', [TransactionController::class, 'creditLimitPrecheck'])->name('transactions.credit-limit-precheck');
    Route::post('/transactions/{transaction}/credit-limit-precheck-update', [TransactionController::class, 'creditLimitPrecheckUpdate'])->name('transactions.credit-limit-precheck-update');
    Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::put('/transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');
    Route::post('/transactions/{transaction}/skip-installment-month', [TransactionController::class, 'skipInstallmentMonth'])
        ->name('transactions.skip-installment-month');

    Route::get('/recorrentes', [RecurringTransactionController::class, 'index'])->name('recurring-transactions.index');
    Route::post('/recorrentes', [RecurringTransactionController::class, 'store'])->name('recurring-transactions.store');
    Route::put('/recorrentes/{recurringTransaction}', [RecurringTransactionController::class, 'update'])->name('recurring-transactions.update');
    Route::delete('/recorrentes/{recurringTransaction}', [RecurringTransactionController::class, 'destroy'])->name('recurring-transactions.destroy');

    Route::get('/dividas', [DebtController::class, 'index'])->name('debts.index');
    Route::post('/dividas', [DebtController::class, 'store'])->name('debts.store');
    Route::put('/dividas/{debt}', [DebtController::class, 'update'])->name('debts.update');
    Route::delete('/dividas/{debt}', [DebtController::class, 'destroy'])->name('debts.destroy');
    Route::patch('/dividas/{debt}/toggle-active', [DebtController::class, 'toggleActive'])->name('debts.toggle-active');
    Route::post('/dividas/{debt}/amortize', [DebtController::class, 'amortize'])->name('debts.amortize');
    Route::post('/dividas/parcelas/{installment}/pagamento', [DebtController::class, 'payInstallment'])->name('debts.installments.pay');
    Route::post('/dividas/parcelas/{installment}/desfazer', [DebtController::class, 'unpayInstallment'])->name('debts.installments.unpay');
    Route::patch('/dividas/parcelas/{installment}/resetar-valor', [DebtController::class, 'resetInstallmentAmount'])->name('debts.installments.reset-amount');
    Route::post('/dividas/{debt}/resetar-parcelas', [DebtController::class, 'resetAllInstallmentsAmount'])->name('debts.reset-all-installments');
    Route::post('/dividas/{debt}/ajustar-parcelas-restantes', [DebtController::class, 'adjustRemainingInstallments'])->name('debts.adjust-remaining-installments');
    Route::post('/dividas/{debt}/parcelas', [DebtController::class, 'storeInstallment'])->name('debts.installments.store');
    Route::patch('/dividas/parcelas/{installment}', [DebtController::class, 'updateInstallment'])->name('debts.installments.update');
    Route::delete('/dividas/parcelas/{installment}', [DebtController::class, 'destroyInstallment'])->name('debts.installments.destroy');
    Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('/accounts/transfer', [AccountTransferController::class, 'store'])->name('accounts.transfer');
    Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::post('/accounts/{account}/juros', [AccountController::class, 'storeInterest'])->name('accounts.interest.store');
    Route::put('/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('/accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');

    Route::get('/faturas-cartao', [CreditCardStatementController::class, 'index'])->name('credit-card-statements.index');
    Route::post('/faturas-cartao/avulsa', [CreditCardStatementController::class, 'storeAvulsa'])
        ->name('credit-card-statements.store-avulsa-direct');
    Route::post('/faturas-cartao/{account}/avulsa', [CreditCardStatementController::class, 'storeAvulsa'])
        ->name('credit-card-statements.store-avulsa');
    Route::put('/faturas-cartao/{account}/{referenceYear}/{referenceMonth}', [CreditCardStatementController::class, 'update'])
        ->whereNumber('referenceYear')
        ->whereNumber('referenceMonth')
        ->name('credit-card-statements.update');
    Route::delete('/faturas-cartao/{account}/{referenceYear}/{referenceMonth}', [CreditCardStatementController::class, 'destroy'])
        ->whereNumber('referenceYear')
        ->whereNumber('referenceMonth')
        ->name('credit-card-statements.destroy');
    Route::post('/faturas-cartao/{account}/{referenceYear}/{referenceMonth}/pagamento', [CreditCardStatementController::class, 'attachPayment'])
        ->whereNumber('referenceYear')
        ->whereNumber('referenceMonth')
        ->name('credit-card-statements.attach-payment');

    Route::get('/budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::post('/budgets/income', [BudgetController::class, 'updateIncome'])->name('budgets.income');
});

Route::middleware(['auth', 'has-couple'])->group(function () {
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::get('/billing/success', [BillingController::class, 'success'])->name('billing.success');
    Route::get('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
});

Route::middleware(['auth', 'duozen-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/assinaturas', [SubscriptionAdminController::class, 'index'])->name('subscriptions.index');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/couple', [CoupleController::class, 'index'])->name('couple.index');
    Route::post('/couple/create', [CoupleController::class, 'create'])->name('couple.create');
    Route::post('/couple/join', [CoupleController::class, 'join'])->name('couple.join');
    Route::post('/couple/invite', [CoupleController::class, 'sendInvite'])
        ->middleware('throttle:10,60')
        ->name('couple.invite');
    Route::post('/couple/invite-code', [CoupleController::class, 'regenerateInviteCode'])
        ->middleware('throttle:10,60')
        ->name('couple.invite-code.regenerate');
    Route::get('/couple/export', [DataExportController::class, 'transactions'])
        ->middleware(['has-couple', 'throttle:10,1'])
        ->name('couple.export');
    Route::put('/couple/update', [CoupleController::class, 'update'])->name('couple.update');
    Route::post('/couple/transfer-billing-owner', [CoupleController::class, 'transferBillingOwner'])->name('couple.transfer-billing-owner');
    Route::post('/couple/leave', [CoupleController::class, 'leave'])->name('couple.leave');
});

require __DIR__.'/auth.php';
