<?php

use App\Http\Controllers\Admin\AgentChangeController;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\AgentReviewController;
use App\Http\Controllers\Admin\AgentRewardController;
use App\Http\Controllers\Admin\AgentSettlementController;
use App\Http\Controllers\Admin\AlertController;
use App\Http\Controllers\Admin\AppReleaseController;
use App\Http\Controllers\Admin\BankImportController;
use App\Http\Controllers\Admin\BusinessCardOrderController as AdminBusinessCardOrders;
use App\Http\Controllers\Admin\CashbackController as AdminCashback;
use App\Http\Controllers\Admin\ChangeRequestController;
use App\Http\Controllers\Admin\ExchangeAddressController;
use App\Http\Controllers\Admin\FeeInvoiceController as AdminFeeInvoices;
use App\Http\Controllers\Admin\InitialFeeController;
use App\Http\Controllers\Admin\InquiryController as AdminInquiries;
use App\Http\Controllers\Admin\JoinFeeController;
use App\Http\Controllers\Admin\MailLogController;
use App\Http\Controllers\Admin\MailTemplateController;
use App\Http\Controllers\Admin\MapController;
use App\Http\Controllers\Admin\MasterController;
use App\Http\Controllers\Admin\MerchantController;
use App\Http\Controllers\Admin\PaymentController as AdminPayments;
use App\Http\Controllers\Admin\RateController;
use App\Http\Controllers\Admin\RefundController as AdminRefunds;
use App\Http\Controllers\Admin\RegistrationDocumentController;
use App\Http\Controllers\Admin\RevenueController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\ShipmentController as AdminShipments;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TerminalController as AdminTerminals;
use App\Http\Controllers\Admin\TerminalOrderController as AdminTerminalOrders;
use App\Http\Controllers\Admin\TermsController;
use App\Http\Controllers\Admin\UnmatchedTransferController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Agent\AgentPagesController;
use App\Http\Controllers\Agent\BusinessCardOrderController as AgentBusinessCardOrders;
use App\Http\Controllers\Agent\PaymentController as AgentPayments;
use App\Http\Controllers\Agent\ProfileController as AgentProfile;
use App\Http\Controllers\Agent\ReferralController as AgentReferrals;
use App\Http\Controllers\Agent\RewardController as AgentRewards;
use App\Http\Controllers\Agent\ShipmentController as AgentShipments;
use App\Http\Controllers\Agent\TerminalOrderController as AgentTerminalOrders;
use App\Http\Controllers\Auth\AdminViewController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MerchantSsoController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\Merchant\AgentController as MerchantAgentController;
use App\Http\Controllers\Merchant\ApiKeyController;
use App\Http\Controllers\Merchant\CashbackController as MerchantCashback;
use App\Http\Controllers\Merchant\FeeInvoiceController as MerchantFeeInvoices;
use App\Http\Controllers\Merchant\InvoiceController as MerchantInvoices;
use App\Http\Controllers\Merchant\PaymentButtonController as MerchantButtons;
use App\Http\Controllers\Merchant\PaymentController as MerchantPayments;
use App\Http\Controllers\Merchant\PaymentLinkController as MerchantLinks;
use App\Http\Controllers\Merchant\ProfileController;
use App\Http\Controllers\Merchant\RefundController as MerchantRefunds;
use App\Http\Controllers\Merchant\SettingsController;
use App\Http\Controllers\Merchant\TerminalController as MerchantTerminals;
use App\Http\Controllers\Merchant\WalletController;
use App\Http\Controllers\Merchant\WebhookEndpointController;
use App\Http\Controllers\Public\AgentApplicationController;
use App\Http\Controllers\Public\ApiDocsController;
use App\Http\Controllers\Public\CheckoutController;
use App\Http\Controllers\Public\InquiryController;
use App\Http\Controllers\Public\MerchantApplicationController;
use App\Http\Controllers\Public\TermsPageController;
use App\Http\Controllers\SecurityController;
use App\Http\Middleware\CustomerLocale;
use App\Support\Portal;
use Illuminate\Support\Facades\Route;

// The same screens for each portal, with route names admin.*, merchant.*, agent.*.
// Served on the portal's own host in production, under /admin, /merchant, /agent otherwise.
foreach (Portal::cases() as $portal) {
    $group = Route::name($portal->value.'.')->prefix($portal->pathPrefix());
    if ($portal->domain()) {
        $group->domain($portal->domain());
    }
    $group->group(function () use ($portal) {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'login'])->name('login.attempt');
        if ($portal !== Portal::Admin) {
            // Carry-over when the ID and password typed belong to the other portal (merchant <-> agent).
            Route::get('login/continue/{token}', [LoginController::class, 'carryOver'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1,login-carry-over')->name('login.continue');
        }
        Route::get('two-factor', [TwoFactorController::class, 'show'])->name('two-factor');
        Route::post('two-factor', [TwoFactorController::class, 'verify'])->name('two-factor.verify');
        Route::post('two-factor/resend', [TwoFactorController::class, 'resend'])->middleware('throttle:10,1,two-factor-resend')->name('two-factor.resend');
        Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1,password-email')->name('password.email');
        Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update');

        if ($portal === Portal::Agent) {
            // Public agent application form (no login).
            Route::prefix('apply')->name('apply.')->controller(AgentApplicationController::class)->group(function () {
                Route::get('/', 'create')->name('create');
                Route::post('/', 'store')->middleware('throttle:10,10,agent-apply-store')->name('store');
                Route::get('done', 'done')->name('done');
                Route::middleware(['signed', 'throttle:10,1,agent-apply-documents'])->group(function () {
                    Route::get('{application}/documents', 'documents')->name('documents');
                    Route::post('{application}/documents', 'resubmit')->name('resubmit');
                });
            });
            Route::get('join-fee-invoice/{fee}', [AgentReferrals::class, 'signedJoinFee'])->middleware(['signed', 'throttle:30,1'])->name('join-fees.signed');
            // Hand-over from the merchant portal for an agent that is also a merchant (one-time token).
            Route::get('sso/{token}', MerchantSsoController::class)->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1,agent-sso')->name('sso');
        }

        if ($portal === Portal::Merchant) {
            // An operator's read-only view of this portal (one-time token from the admin portal).
            // Hand-over back from the agent portal (an agent that is also this merchant).
            Route::get('from-agent/{token}', [MerchantSsoController::class, 'fromAgent'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1,merchant-sso')->name('agent-return');
            Route::get('view-as/{token}', [AdminViewController::class, 'start'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1,admin-view')->name('view-as');
            Route::post('view-as/end', [AdminViewController::class, 'end'])->middleware('auth:merchant')->name('view-as.end');
            // Public application form (no login).
            Route::prefix('apply')->name('apply.')->controller(MerchantApplicationController::class)->group(function () {
                Route::get('/', 'create')->name('create');
                Route::post('/', 'store')->middleware('throttle:10,10,apply-store')->name('store');
                Route::get('done', 'done')->name('done');
                Route::middleware(['signed', 'throttle:10,1,apply-documents'])->group(function () {
                    Route::get('{application}/documents', 'documents')->name('documents');
                    Route::post('{application}/documents', 'resubmit')->name('resubmit');
                });
            });
        }

        Route::middleware(['auth:'.$portal->guard(), 'account.active'])->group(function () use ($portal) {
            Route::get('/', DashboardController::class)->name('dashboard');
            Route::post('logout', [LoginController::class, 'logout'])->name('logout');
            Route::get('security', [SecurityController::class, 'show'])->name('security');
            Route::get('manual', ManualController::class)->name('manual');
            Route::post('security/totp', [SecurityController::class, 'startTotp'])->name('security.totp.start');
            Route::post('security/totp/confirm', [SecurityController::class, 'confirmTotp'])->name('security.totp.confirm');
            Route::delete('security/totp', [SecurityController::class, 'disableTotp'])->name('security.totp.disable');
            Route::post('security/backup-codes', [SecurityController::class, 'regenerateBackupCodes'])->name('security.backup');
            Route::put('security/password', [SecurityController::class, 'updatePassword'])->name('security.password');
            Route::post('security/two-factor-off', [SecurityController::class, 'turnOff'])->name('security.off');
            Route::post('security/two-factor-on', [SecurityController::class, 'turnOn'])->name('security.on');

            if ($portal === Portal::Admin) {
                Route::get('merchants.csv', [MerchantController::class, 'csv'])->middleware('throttle:10,1,merchants-csv')->name('merchants.csv');
                Route::prefix('merchants')->name('merchants.')->controller(MerchantController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware('admin.role:super,admin,reviewer')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{merchant}/edit', 'edit')->name('edit');
                        Route::put('{merchant}', 'update')->name('update');
                        Route::post('{merchant}/users/{user}/invitation', 'resendInvitation')->name('invitation');
                        Route::put('{merchant}/users/{user}/email', 'changeEmail')->name('users.email');
                        Route::post('{merchant}/documents', [RegistrationDocumentController::class, 'storeForMerchant'])->name('documents.store');
                        Route::post('{merchant}/view-as', [AdminViewController::class, 'open'])->middleware('throttle:20,1,admin-view-open')->name('view-as');
                    });
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::post('{merchant}/suspend', 'suspend')->name('suspend');
                        Route::post('{merchant}/resume', 'resume')->name('resume');
                    });
                    Route::get('{merchant}', 'show')->name('show');
                });
                Route::get('registration-documents/{document}', [RegistrationDocumentController::class, 'show'])->whereNumber('document')
                    ->middleware('admin.role:super,admin,reviewer')->name('registration-documents.show');
                Route::prefix('reviews/changes')->name('reviews.changes.')->controller(ChangeRequestController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{change}', 'show')->whereNumber('change')->name('show');
                    Route::get('{change}/document', 'document')->whereNumber('change')->middleware('admin.role:super,admin,reviewer')->name('document');
                    Route::middleware('admin.role:super,admin,reviewer')->group(function () {
                        Route::post('{change}/approve', 'approve')->whereNumber('change')->name('approve');
                        Route::post('{change}/reject', 'reject')->whereNumber('change')->name('reject');
                    });
                });
                Route::prefix('reviews')->name('reviews.')->controller(ReviewController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{application}', 'show')->name('show');
                    Route::get('{application}/documents/{document}', 'document')->middleware('admin.role:super,admin,reviewer')->name('document');
                    Route::middleware('admin.role:super,admin,reviewer')->group(function () {
                        Route::post('{application}/assign', 'assign')->name('assign');
                        Route::get('{application}/edit', 'edit')->name('edit');
                        Route::put('{application}', 'update')->name('update');
                        Route::post('{application}/documents', 'checkDocuments')->name('documents');
                        Route::post('{application}/screen', 'screen')->name('screen');
                        Route::post('{application}/approve', 'approve')->name('approve');
                        Route::post('{application}/reject', 'reject')->name('reject');
                    });
                });
                Route::prefix('terms')->name('terms.')->controller(TermsController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware('admin.role:super')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{terms}/edit', 'edit')->name('edit');
                        Route::put('{terms}', 'update')->name('update');
                    });
                    Route::get('{terms}', 'show')->whereNumber('terms')->name('show');
                });
                Route::prefix('mail-templates')->name('mail-templates.')->controller(MailTemplateController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{mail}/{variant}', 'edit')->where(['mail' => '[A-Za-z]+', 'variant' => '[a-z_]+'])->name('edit');
                    Route::put('{mail}/{variant}', 'update')->where(['mail' => '[A-Za-z]+', 'variant' => '[a-z_]+'])
                        ->middleware('admin.role:super,admin')->name('update');
                });
                Route::prefix('shipping')->name('shipping.')->controller(AdminShipments::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::post('{shipment}/ship', 'ship')->name('ship');
                        Route::post('{shipment}/resend', 'resend')->name('resend');
                        Route::post('{shipment}/cancel', 'cancel')->name('cancel');
                    });
                    Route::get('{shipment}', 'show')->name('show');
                });
                Route::prefix('terminals')->name('terminals.')->controller(AdminTerminals::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{terminal}', 'show')->name('show');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::post('/', 'store')->name('store');
                        Route::put('{terminal}', 'update')->name('update');
                        Route::post('{terminal}/stop', 'stop')->name('stop');
                        Route::post('{terminal}/retire', 'retire')->name('retire');
                    });
                });
                Route::prefix('terminal-orders')->name('terminal-orders.')->controller(AdminTerminalOrders::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{order}', 'show')->name('show');
                    Route::post('{order}/paid', 'markPaid')->middleware('admin.role:super,admin,accounting')->name('paid');
                    Route::post('{order}/refunded', 'refunded')->middleware('admin.role:super,admin,accounting')->name('refunded');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::post('{order}/assign', 'assign')->name('assign');
                        Route::post('{order}/ship', 'ship')->name('ship');
                        Route::post('{order}/delivered', 'delivered')->name('delivered');
                        Route::post('{order}/cancel', 'cancel')->name('cancel');
                        Route::post('{order}/resend', 'resend')->name('resend');
                    });
                });
                Route::prefix('business-card-orders')->name('business-card-orders.')->controller(AdminBusinessCardOrders::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{cardOrder}', 'show')->name('show');
                    Route::post('{cardOrder}/paid', 'markPaid')->middleware('admin.role:super,admin,accounting')->name('paid');
                    Route::post('{cardOrder}/refunded', 'refunded')->middleware('admin.role:super,admin,accounting')->name('refunded');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::post('{cardOrder}/produce', 'produce')->name('produce');
                        Route::post('{cardOrder}/ship', 'ship')->name('ship');
                        Route::post('{cardOrder}/cancel', 'cancel')->name('cancel');
                    });
                });
                Route::get('agent-rewards', [AgentRewardController::class, 'index'])->middleware('admin.role:super,admin,accounting')->name('agent-rewards.index');
                Route::get('agent-rewards/{agent}', [AgentRewardController::class, 'show'])->middleware('admin.role:super,admin,accounting')->name('agent-rewards.show');
                Route::middleware('admin.role:super,admin,accounting')->prefix('agent-settlements')->name('agent-settlements.')->controller(AgentSettlementController::class)->group(function () {
                    Route::post('confirm', 'confirm')->name('confirm');
                    Route::post('transfer', 'transfer')->name('transfer');
                    Route::post('paid-bulk', 'paidBulk')->name('paid-bulk');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::get('source', 'editSource')->name('source');
                        Route::put('source', 'updateSource')->name('source.update');
                    });
                    Route::get('{settlement}', 'show')->name('show');
                    Route::post('{settlement}/paid', 'paid')->name('paid');
                    Route::post('{settlement}/resend', 'resend')->middleware('throttle:10,1,settlement-resend')->name('resend');
                });
                Route::middleware('admin.role:super,admin,accounting')->prefix('bank-imports')->name('bank-imports.')->controller(BankImportController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->middleware('throttle:20,1,bank-import')->name('store');
                    Route::post('deposits/{deposit}/link', 'link')->name('link');
                    Route::post('deposits/{deposit}/ignore', 'ignore')->name('ignore');
                    Route::post('deposits/{deposit}/restore', 'restore')->name('restore');
                    Route::post('deposits/{deposit}/unmatch', 'unmatch')->name('unmatch');
                });
                Route::get('map', [MapController::class, 'index'])->name('map');
                Route::get('map/csv', [MapController::class, 'csv'])->middleware('throttle:20,1')->name('map.csv');
                Route::get('updates', [UpdateController::class, 'index'])->middleware('admin.role:super,admin')->name('updates.index');
                Route::get('exchange-addresses', [ExchangeAddressController::class, 'index'])->middleware('admin.role:super,admin,reviewer')->name('exchange-addresses.index');
                Route::middleware('admin.role:super,admin')->group(function () {
                    Route::post('exchange-addresses', [ExchangeAddressController::class, 'store'])->name('exchange-addresses.store');
                    Route::post('exchange-addresses/import', [ExchangeAddressController::class, 'import'])->middleware('throttle:10,1,exchange-import')->name('exchange-addresses.import');
                    Route::delete('exchange-addresses/{address}', [ExchangeAddressController::class, 'destroy'])->whereNumber('address')->name('exchange-addresses.destroy');
                });
                Route::middleware('admin.role:super,admin')->prefix('app-releases')->name('app-releases.')->controller(AppReleaseController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->middleware('throttle:10,1,app-release')->name('store');
                    Route::get('{release}/apk', 'download')->whereNumber('release')->name('download');
                    Route::post('{release}/withdraw', 'withdraw')->whereNumber('release')->name('withdraw');
                    Route::post('{release}/publish', 'publish')->whereNumber('release')->name('publish');
                });
                Route::middleware('admin.role:super,admin')->group(function () {
                    Route::get('mail-logs', [MailLogController::class, 'index'])->name('mail-logs.index');
                    Route::post('mail-logs/test', [MailLogController::class, 'test'])->middleware('throttle:10,1,mail-test')->name('mail-logs.test');
                });
                Route::get('inquiries', [AdminInquiries::class, 'index'])->name('inquiries.index');
                Route::get('system', [SystemController::class, 'index'])->middleware('admin.role:super,admin')->name('system');
                Route::put('system/maintenance', [SystemController::class, 'maintenance'])->middleware('admin.role:super')->name('system.maintenance');
                Route::get('revenue', [RevenueController::class, 'index'])->middleware('admin.role:super,admin,accounting')->name('revenue');
                Route::get('revenue/csv', [RevenueController::class, 'csv'])->middleware('admin.role:super,admin,accounting')->name('revenue.csv');
                Route::get('revenue/journal', [RevenueController::class, 'journal'])->middleware('admin.role:super,admin,accounting')->name('revenue.journal');
                Route::middleware('admin.role:super,admin,accounting')->prefix('cashback')->name('cashback.')->controller(AdminCashback::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('confirm', 'confirm')->name('confirm');
                    Route::post('transfer', 'transfer')->name('transfer');
                    Route::post('paid-bulk', 'paidBulk')->name('paid-bulk');
                    Route::get('{cashback}', 'show')->name('show');
                    Route::post('{cashback}/resend', 'resend')->middleware('throttle:10,1,cashback-resend')->name('resend');
                });
                Route::prefix('initial-fees')->name('initial-fees.')->controller(InitialFeeController::class)->group(function () {
                    Route::get('{fee}', 'show')->name('show');
                    Route::middleware('admin.role:super,admin,accounting')->group(function () {
                        Route::post('issue/{merchant}', 'issue')->name('issue');
                        Route::post('waive/{merchant}', 'waive')->name('waive');
                        Route::post('months/{merchant}', 'months')->name('months');
                        Route::post('{fee}/paid', 'paid')->name('paid');
                        Route::post('{fee}/unpaid', 'unpaid')->name('unpaid');
                        Route::post('{fee}/void', 'void')->name('void');
                        Route::post('{fee}/resend', 'resend')->middleware('throttle:10,1,initial-fee-resend')->name('resend');
                    });
                });
                Route::prefix('join-fees')->name('join-fees.')->controller(JoinFeeController::class)->group(function () {
                    Route::get('{fee}', 'show')->name('show');
                    Route::middleware('admin.role:super,admin,accounting')->group(function () {
                        Route::post('issue/{agent}', 'issue')->name('issue');
                        Route::post('{fee}/paid', 'paid')->name('paid');
                        Route::post('{fee}/void', 'void')->name('void');
                        Route::post('{fee}/resend', 'resend')->middleware('throttle:10,1,join-fee-resend')->name('resend');
                    });
                });
                Route::prefix('agent-changes')->name('agent-changes.')->controller(AgentChangeController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{change}', 'show')->whereNumber('change')->name('show');
                    Route::get('{change}/document', 'document')->whereNumber('change')->middleware('admin.role:super,admin,reviewer')->name('document');
                    Route::middleware('admin.role:super,admin,reviewer')->group(function () {
                        Route::post('{change}/approve', 'approve')->whereNumber('change')->name('approve');
                        Route::post('{change}/reject', 'reject')->whereNumber('change')->name('reject');
                    });
                });
                Route::prefix('agent-reviews')->name('agent-reviews.')->controller(AgentReviewController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{application}', 'show')->name('show');
                    Route::get('{application}/documents/{kind}', 'document')->whereIn('kind', ['identity', 'identity_back', 'registration'])->middleware('admin.role:super,admin,reviewer')->name('document');
                    Route::middleware('admin.role:super,admin,reviewer')->group(function () {
                        Route::post('{application}/assign', 'assign')->name('assign');
                        Route::post('{application}/documents', 'checkDocuments')->name('documents');
                        Route::post('{application}/screen', 'screen')->name('screen');
                        Route::post('{application}/approve', 'approve')->name('approve');
                        Route::post('{application}/reject', 'reject')->name('reject');
                    });
                });
                Route::get('agents.csv', [AgentController::class, 'csv'])->middleware('throttle:10,1,agents-csv')->name('agents.csv');
                Route::prefix('agents')->name('agents.')->controller(AgentController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{agent}/edit', 'edit')->name('edit');
                        Route::put('{agent}', 'update')->name('update');
                        Route::post('{agent}/suspend', 'suspend')->name('suspend');
                        Route::post('{agent}/resume', 'resume')->name('resume');
                        Route::post('{agent}/users/{user}/invitation', 'resendInvitation')->name('invitation');
                        Route::post('{agent}/documents', [RegistrationDocumentController::class, 'storeForAgent'])->name('documents.store');
                    });
                    Route::get('{agent}', 'show')->name('show');
                });
                Route::get('payments', [AdminPayments::class, 'index'])->name('payments.index');
                Route::get('payments.csv', [AdminPayments::class, 'csv'])->middleware('throttle:10,1,payments-csv')->name('payments.csv');
                Route::get('payments/{payment}', [AdminPayments::class, 'show'])->name('payments.show');
                Route::post('payments/{payment}/complete', [AdminPayments::class, 'complete'])->middleware('admin.role:super,admin')->name('payments.complete');
                Route::put('payments/{payment}/memo', [AdminPayments::class, 'memo'])->middleware('admin.role:super,admin,reviewer,accounting')->name('payments.memo');
                Route::get('refunds', [AdminRefunds::class, 'index'])->name('refunds.index');
                Route::get('refunds.csv', [AdminRefunds::class, 'csv'])->middleware('throttle:10,1,refunds-csv')->name('refunds.csv');
                Route::get('refunds/{refund}', [AdminRefunds::class, 'show'])->name('refunds.show');
                Route::prefix('fee-invoices')->name('fee-invoices.')->controller(AdminFeeInvoices::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::middleware('admin.role:super,admin')->group(function () {
                        Route::get('issuer', 'editIssuer')->name('issuer');
                        Route::put('issuer', 'updateIssuer')->name('issuer.update');
                    });
                    Route::middleware('admin.role:super,admin,accounting')->group(function () {
                        Route::post('close', 'prepare')->name('prepare');
                        Route::post('close/{close}/confirm', 'confirm')->name('confirm');
                        Route::post('{invoice}/paid', 'markPaid')->name('paid');
                        Route::post('{invoice}/unpaid', 'markUnpaid')->name('unpaid');
                        Route::post('{invoice}/void', 'void')->name('void');
                        Route::post('{invoice}/reissue', 'reissue')->name('reissue');
                        Route::post('{invoice}/resend', 'resend')->name('resend');
                    });
                    Route::get('{invoice}', 'show')->name('show');
                });
                Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
                Route::get('unmatched', [UnmatchedTransferController::class, 'index'])->name('unmatched.index');
                Route::middleware('admin.role:super,admin')->group(function () {
                    Route::post('unmatched/{transfer}/assign', [UnmatchedTransferController::class, 'assign'])->whereNumber('transfer')->name('unmatched.assign');
                    Route::post('unmatched/{transfer}/dismiss', [UnmatchedTransferController::class, 'dismiss'])->whereNumber('transfer')->name('unmatched.dismiss');
                });
                Route::post('alerts/{alert}/resolve', [AlertController::class, 'resolve'])->middleware('admin.role:super,admin')->whereNumber('alert')->name('alerts.resolve');
                Route::get('rates', [RateController::class, 'index'])->name('rates.index');
                Route::post('rates/refresh', [RateController::class, 'refresh'])->middleware(['admin.role:super,admin,accounting', 'throttle:6,1,rates-refresh'])->name('rates.refresh');
                Route::put('rates', [RateController::class, 'update'])->middleware('admin.role:super,admin')->name('rates.update');
                Route::get('masters', [MasterController::class, 'index'])->name('masters.index');
                Route::middleware('admin.role:super,admin')->group(function () {
                    Route::post('masters/{kind}', [MasterController::class, 'store'])->whereIn('kind', ['fee', 'tax', 'price', 'rank'])->name('masters.store');
                    Route::put('masters/ranks/{rank}/applications', [MasterController::class, 'rankApplications'])->name('masters.rank-applications');
                    Route::put('masters/shipping-prefectures', [MasterController::class, 'shippingPrefectures'])->name('masters.shipping');
                    Route::post('masters/cashback', [MasterController::class, 'cashbackTiers'])->name('masters.cashback');
                    Route::delete('masters/cashback/{date}', [MasterController::class, 'destroyCashbackTiers'])->where('date', '\d{4}-\d{2}-\d{2}')->name('masters.cashback.destroy');
                    Route::put('masters/cashback-min-payout', [MasterController::class, 'cashbackMinPayout'])->name('masters.cashback.min');
                    Route::delete('masters/{kind}/{id}', [MasterController::class, 'destroy'])->whereIn('kind', ['fee', 'tax', 'price', 'rank'])->where('id', '[0-9]{1,9}')->name('masters.destroy');
                });
                Route::middleware('admin.role:super')->prefix('staff')->name('staff.')->controller(StaffController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::get('{staff}/edit', 'edit')->name('edit');
                    Route::put('{staff}', 'update')->name('update');
                    Route::post('{staff}/two-factor-reset', 'resetTwoFactor')->name('two-factor-reset');
                    Route::post('{staff}/invitation', 'resendInvitation')->name('invitation');
                });
            }

            if ($portal === Portal::Merchant) {
                Route::get('agent', [MerchantAgentController::class, 'show'])->name('agent.show');
                Route::post('agent', [MerchantAgentController::class, 'store'])->middleware('throttle:10,10,merchant-agent-apply')->name('agent.store');
                Route::get('agent/open', [MerchantAgentController::class, 'open'])->middleware('throttle:60,1,merchant-agent-open')->name('agent.open');
                Route::get('payments', [MerchantPayments::class, 'index'])->name('payments.index');
                Route::get('payments.csv', [MerchantPayments::class, 'csv'])->middleware('throttle:10,1,payments-csv')->name('payments.csv');
                Route::get('payments/{payment}', [MerchantPayments::class, 'show'])->name('payments.show');
                Route::get('unmatched', [MerchantPayments::class, 'unmatched'])->name('unmatched.index');
                Route::post('alerts/ack', [MerchantPayments::class, 'ackAlerts'])->middleware('throttle:30,1,alerts-ack')->name('alerts.ack');
                Route::put('payments/{payment}/memo', [MerchantPayments::class, 'memo'])->name('payments.memo');
                Route::post('payments/{payment}/cancel', [MerchantPayments::class, 'cancel'])->name('payments.cancel');
                Route::get('payments/{payment}/refunds/create', [MerchantRefunds::class, 'create'])->name('refunds.create');
                Route::post('payments/{payment}/refunds', [MerchantRefunds::class, 'store'])->name('refunds.store');
                Route::get('fee-invoices', [MerchantFeeInvoices::class, 'index'])->name('fee-invoices.index');
                Route::get('cashback', [MerchantCashback::class, 'index'])->name('cashback.index');
                Route::get('cashback/{period}', [MerchantCashback::class, 'show'])->where('period', '\d{4}-\d{2}')->name('cashback.show');
                Route::get('fee-invoices/{invoice}', [MerchantFeeInvoices::class, 'show'])->name('fee-invoices.show');
                Route::get('fee-invoices/{invoice}/csv', [MerchantFeeInvoices::class, 'csv'])->name('fee-invoices.csv');
                Route::get('initial-fees/{fee}', [MerchantFeeInvoices::class, 'initialFee'])->name('initial-fees.show');
                Route::get('refunds.csv', [MerchantRefunds::class, 'csv'])->middleware('throttle:10,1,refunds-csv')->name('refunds.csv');
                Route::prefix('refunds')->name('refunds.')->controller(MerchantRefunds::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{refund}/paper', 'paper')->name('paper');
                    Route::get('{refund}', 'show')->name('show');
                    Route::get('{refund}/edit', 'edit')->name('edit');
                    Route::put('{refund}', 'update')->name('update');
                    Route::post('{refund}/cancel', 'cancel')->name('cancel');
                });
                Route::prefix('links')->name('links.')->controller(MerchantLinks::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->middleware('throttle:20,1,links-store')->name('store');
                    Route::get('{link}', 'show')->name('show');
                    Route::post('{link}/resend', 'resend')->middleware('throttle:10,1,links-resend')->name('resend');
                    Route::post('{link}/extend', 'extend')->name('extend');
                    Route::post('{link}/disable', 'disable')->name('disable');
                });
                Route::get('api', [ApiKeyController::class, 'index'])->name('api');
                Route::post('api/keys', [ApiKeyController::class, 'store'])->middleware('throttle:5,1,api-keys')->name('api.keys.store');
                Route::post('api/keys/{key}/ips', [ApiKeyController::class, 'ips'])->whereNumber('key')->middleware('throttle:20,1,api-key-ips')->name('api.keys.ips');
                Route::post('api/keys/{key}/revoke', [ApiKeyController::class, 'revoke'])->whereNumber('key')->name('api.keys.revoke');
                Route::prefix('api/webhooks')->name('webhooks.')->controller(WebhookEndpointController::class)->group(function () {
                    Route::post('/', 'store')->middleware('throttle:10,1,webhooks-store')->name('store');
                    Route::get('{endpoint}', 'show')->name('show');
                    Route::put('{endpoint}', 'update')->middleware('throttle:20,1,webhooks-update')->name('update');
                    Route::post('{endpoint}/toggle', 'toggle')->name('toggle');
                    Route::post('{endpoint}/rotate', 'rotate')->middleware('throttle:5,1,webhooks-rotate')->name('rotate');
                    Route::delete('{endpoint}', 'destroy')->name('destroy');
                    Route::post('{endpoint}/ping', 'ping')->middleware('throttle:10,1,webhooks-ping')->name('ping');
                    Route::post('{endpoint}/deliveries/{delivery}/redeliver', 'redeliver')->whereNumber('delivery')->middleware('throttle:20,1,webhooks-redeliver')->name('redeliver');
                });
                Route::prefix('buttons')->name('buttons.')->controller(MerchantButtons::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->middleware('throttle:20,1,buttons-store')->name('store');
                    Route::get('{button}', 'show')->name('show');
                    Route::put('{button}', 'update')->name('update');
                    Route::post('{button}/toggle', 'toggle')->name('toggle');
                });
                Route::prefix('invoices')->name('invoices.')->controller(MerchantInvoices::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->middleware('throttle:20,1,invoices-store')->name('store');
                    Route::get('{invoice}', 'show')->whereNumber('invoice')->name('show');
                    Route::get('{invoice}/edit', 'edit')->whereNumber('invoice')->name('edit');
                    Route::put('{invoice}', 'update')->whereNumber('invoice')->middleware('throttle:20,1,invoices-update')->name('update');
                    Route::post('{invoice}/issue', 'issue')->whereNumber('invoice')->middleware('throttle:10,1,invoices-issue')->name('issue');
                    Route::post('{invoice}/resend', 'resend')->whereNumber('invoice')->middleware('throttle:10,1,invoices-resend')->name('resend');
                    Route::post('{invoice}/void', 'void')->whereNumber('invoice')->name('void');
                    Route::post('{invoice}/duplicate', 'duplicate')->whereNumber('invoice')->name('duplicate');
                    Route::delete('{invoice}', 'destroy')->whereNumber('invoice')->name('destroy');
                });
                Route::post('setup/hide', [DashboardController::class, 'hideSetup'])->name('setup.hide');
                Route::get('profile', [ProfileController::class, 'show'])->name('profile');
                Route::get('profile/change', [ProfileController::class, 'create'])->name('profile.change');
                Route::post('profile/change', [ProfileController::class, 'store'])->middleware('throttle:10,1,profile-change-store')->name('profile.change.store');
                Route::post('profile/map', [ProfileController::class, 'map'])->middleware('throttle:20,1,profile-map')->name('profile.map');
                Route::post('profile/change/{change}/cancel', [ProfileController::class, 'cancel'])->whereNumber('change')->name('profile.change.cancel');
                Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
                Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
                Route::put('settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');
                Route::post('settings/seal', [SettingsController::class, 'updateSeal'])->middleware('throttle:10,1,settings-seal')->name('settings.seal');
                Route::delete('settings/seal', [SettingsController::class, 'destroySeal'])->name('settings.seal.destroy');
                Route::get('terminals', [MerchantTerminals::class, 'index'])->name('terminals.index');
                Route::get('terminals/app', [MerchantTerminals::class, 'app'])->middleware('throttle:10,1,terminal-app')->name('terminals.app');
                Route::post('terminals/key', [MerchantTerminals::class, 'issueKey'])->middleware('throttle:10,1,terminals-key')->name('terminals.key');
                Route::get('terminals/{terminal}', [MerchantTerminals::class, 'show'])->whereNumber('terminal')->name('terminals.show');
                Route::put('terminals/{terminal}', [MerchantTerminals::class, 'update'])->whereNumber('terminal')->name('terminals.update');
                Route::post('terminals/{terminal}/stop', [MerchantTerminals::class, 'stop'])->whereNumber('terminal')->name('terminals.stop');
                Route::prefix('wallets')->name('wallets.')->controller(WalletController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{currency}', 'edit')->name('edit');
                    Route::post('{currency}/check', 'check')->middleware('throttle:10,1,wallets-check')->name('check');
                    Route::get('{currency}/confirm', 'confirm')->name('confirm');
                    Route::get('{currency}/detail', 'show')->name('show');
                    Route::post('{currency}', 'store')->middleware('throttle:10,1,wallets-store')->name('store');
                });
            }

            if ($portal === Portal::Agent) {
                Route::get('to-merchant', [MerchantSsoController::class, 'toMerchant'])->middleware('throttle:60,1,agent-to-merchant')->name('to-merchant');
                Route::get('urls', [AgentPagesController::class, 'urls'])->name('urls');
                Route::get('merchants', [AgentPagesController::class, 'merchants'])->name('merchants.index');
                Route::get('payments', [AgentPayments::class, 'index'])->name('payments.index');
                Route::get('payments.csv', [AgentPayments::class, 'csv'])->middleware('throttle:10,1,payments-csv')->name('payments.csv');
                Route::get('referrals', [AgentReferrals::class, 'index'])->name('referrals.index');
                Route::get('join-fees/{fee}', [AgentReferrals::class, 'joinFee'])->name('join-fees.show');
                Route::get('profile', [AgentProfile::class, 'show'])->name('profile');
                Route::get('profile/change', [AgentProfile::class, 'create'])->name('profile.change');
                Route::post('profile/change', [AgentProfile::class, 'store'])->middleware('throttle:10,1,agent-profile-change')->name('profile.change.store');
                Route::post('profile/change/{change}/cancel', [AgentProfile::class, 'cancel'])->whereNumber('change')->name('profile.change.cancel');
                Route::get('shop', [AgentTerminalOrders::class, 'shop'])->name('shop');
                Route::post('shop/confirm', [AgentTerminalOrders::class, 'confirm'])->name('shop.confirm');
                Route::get('shop/confirm', [AgentTerminalOrders::class, 'review'])->name('shop.confirm.show');
                Route::post('orders', [AgentTerminalOrders::class, 'store'])->middleware('throttle:10,1,orders-store')->name('orders.store');
                Route::get('orders', [AgentTerminalOrders::class, 'index'])->name('orders.index');
                Route::get('orders/{order}', [AgentTerminalOrders::class, 'show'])->name('orders.show');
                Route::post('orders/{order}/cancel', [AgentTerminalOrders::class, 'cancel'])->name('orders.cancel');
                Route::post('orders/{order}/delivered', [AgentTerminalOrders::class, 'delivered'])->name('orders.delivered');
                Route::get('stock', [AgentTerminalOrders::class, 'stock'])->name('stock.index');
                Route::prefix('business-cards')->name('business-cards.')->controller(AgentBusinessCardOrders::class)->group(function () {
                    Route::get('order', 'shop')->name('shop');
                    Route::post('order/confirm', 'confirm')->name('confirm');
                    Route::get('order/confirm', 'review')->name('confirm.show');
                    Route::match(['get', 'post'], 'order/back', 'back')->name('back');
                    Route::post('/', 'store')->middleware('throttle:10,1,business-cards-store')->name('store');
                    Route::get('/', 'index')->name('index');
                    Route::get('{cardOrder}', 'show')->name('show');
                    Route::post('{cardOrder}/cancel', 'cancel')->name('cancel');
                });
                Route::get('rewards', [AgentRewards::class, 'index'])->name('rewards.index');
                Route::get('rewards/settlements/{settlement}', [AgentRewards::class, 'settlement'])->name('rewards.settlement');
                Route::get('shipments/{shipment}', [AgentShipments::class, 'show'])->name('shipments.show');
                Route::post('shipments/{shipment}/ship', [AgentShipments::class, 'ship'])->name('shipments.ship');
            }
        });
    });
}

// Customer payment pages (no login): on PAY_DOMAIN, else the merchant host, else under the shared host.
$pay = Route::name('pay.')->controller(CheckoutController::class)->middleware(CustomerLocale::class);
if ($host = config('portals.domains.pay') ?: Portal::Merchant->domain()) {
    $pay->domain($host);
}
$pay->group(function () {
    Route::get('l/{token}', 'link')->middleware('throttle:60,1,pay-link')->name('link');
    Route::post('l/{token}', 'start')->middleware('throttle:20,1,pay-start')->name('start');
    Route::get('i/{token}', 'invoice')->middleware('throttle:60,1,pay-invoice')->name('invoice');
    Route::post('i/{token}', 'invoiceStart')->middleware('throttle:20,1,pay-invoice-start')->name('invoice.start');
    Route::get('b/{button}', 'button')->middleware('throttle:60,1,pay-button')->name('button');
    Route::post('b/{button}', 'buttonStart')->middleware('throttle:20,1,pay-button-start')->name('button.start');
    Route::get('b/{button}/config', 'buttonConfig')->middleware('throttle:120,1,pay-button-config')->name('button.config');
    Route::get('v1/button.js', 'buttonJs')->name('button-js');
    Route::get('pay/{payment}', 'show')->middleware('throttle:60,1,pay-show')->name('show');
    Route::get('pay/{payment}/status', 'status')->middleware('throttle:120,1,pay-status')->name('status');
    Route::post('pay/{payment}/currency', 'currency')->middleware('throttle:20,1,pay-currency')->name('currency');
    Route::post('pay/{payment}/cancel', 'cancel')->middleware('throttle:20,1,pay-cancel')->name('cancel');
    Route::get('pay/{payment}/receipt', 'receiptPaper')->middleware('throttle:60,1,pay-receipt-paper')->name('receipt.show');
    Route::post('pay/{payment}/receipt', 'receipt')->middleware('throttle:5,10,pay-receipt')->name('receipt');
    Route::post('pay/{payment}/test/{action}', 'test')->whereIn('action', ['detect', 'underpay', 'confirm', 'expire', 'delay'])->middleware('throttle:30,1,pay-test')->name('test');
});

// Links sent before the payment pages moved to PAY_DOMAIN keep working on the merchant host.
if (config('portals.domains.pay') && Portal::Merchant->domain() && config('portals.domains.pay') !== Portal::Merchant->domain()) {
    Route::domain(Portal::Merchant->domain())->group(function () {
        Route::get('l/{token}', fn (string $token) => redirect()->route('pay.link', $token, 301));
        Route::get('pay/{payment}', fn (string $payment) => redirect()->route('pay.show', $payment, 301));
    });
}

// Contact forms of the corporate site (www, a static site) post here, on every host.
Route::post('inquiry', [InquiryController::class, 'store'])->middleware('throttle:5,10,inquiry')->name('inquiry.store');

// Public terms pages, on every host.
Route::get('terms/merchant', [TermsPageController::class, 'show'])->defaults('kind', 'merchant')->name('terms.merchant');
Route::get('terms/agent', [TermsPageController::class, 'show'])->defaults('kind', 'agent')->name('terms.agent');
Route::get('terms/user', [TermsPageController::class, 'show'])->defaults('kind', 'user')->name('terms.user');

// Public API reference, on every host.
Route::get('docs/api/openapi.json', [ApiDocsController::class, 'openapi'])->name('docs.api.openapi');
Route::get('docs/api/{page?}', [ApiDocsController::class, 'show'])
    ->whereIn('page', array_keys(ApiDocsController::PAGES))->name('docs.api');

// Shared host (staging / local): the bare root goes to the merchant login.
if (! Portal::Merchant->domain()) {
    Route::redirect('/', '/merchant/login');
}
