<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\UnitController; 
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\PayeeController;
use App\Http\Controllers\PaymentController; 
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenancyController; 
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\CleaningController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WaterReadingController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MpesaController;
use App\Modules\Subscriptions\Controllers\SubscriptionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AccountManagerController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\RoleController;

require __DIR__ . '/mpesa.php';

// DIRECT CAMPAIGN ROUTE - For viewing campaign details (FIXED)
Route::middleware(['auth', 'access:sms'])->get('/campaign/{id}', function($id) {
    try {
        // Through the model, so a company only opens its own campaigns (the raw table below has no such filter).
        if (! \App\Modules\SMS\Models\SmsCampaign::whereKey($id)->exists()) {
            return response()->json(['error' => 'Campaign not found'], 404);
        }
        // Clear query cache to ensure fresh data on each request
        DB::connection()->getQueryLog();
        
        $campaign = DB::table('sms_campaigns')->where('id', $id)->first();
        if (!$campaign) {
            return response()->json(['error' => 'Campaign not found'], 404);
        }
        
        // Get recipients with tenant data
        $recipients = DB::table('campaign_recipients')
            ->where('campaign_id', $id)
            ->get()
            ->map(function($recipient) {
                $tenant = null;
                $user = null;
                $unit = null;
                $property = null;
                $tenantName = 'Unknown';
                $unitNumber = 'N/A';
                $propertyName = 'N/A';
                
                // Try to find tenant by tenant_id first
                if ($recipient->tenant_id) {
                    $tenant = DB::table('tenants')->where('id', $recipient->tenant_id)->first();
                    if ($tenant) {
                        if ($tenant->user_id) {
                            $user = DB::table('users')->where('id', $tenant->user_id)->first();
                            $tenantName = $user ? $user->name : 'Unknown';
                        } else {
                            $tenantName = $tenant->name ?? 'Unknown';
                        }
                        
                        $tenancy = DB::table('tenancies')
                            ->where('tenant_id', $tenant->id)
                            ->where('status', 'active')
                            ->first();
                        if ($tenancy && $tenancy->unit_id) {
                            $unit = DB::table('units')->where('id', $tenancy->unit_id)->first();
                            if ($unit) {
                                $unitNumber = $unit->unit_number ?? 'N/A';
                                if ($unit->property_id) {
                                    $property = DB::table('properties')->where('id', $unit->property_id)->first();
                                    $propertyName = $property ? $property->name : 'N/A';
                                }
                            }
                        }
                    }
                } else {
                    // Try to find tenant by phone number
                    $phone = $recipient->phone_number;
                    if (!empty($phone)) {
                        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
                        if (strlen($cleanPhone) >= 9) {
                            if (substr($cleanPhone, 0, 1) === '0') {
                                $cleanPhone = substr($cleanPhone, 1);
                            }
                            if (substr($cleanPhone, 0, 3) !== '254') {
                                $cleanPhone = '254' . $cleanPhone;
                            }
                            
                            // Try to find user by phone
                            $user = DB::table('users')
                                ->where('phone', 'like', '%' . substr($cleanPhone, -9))
                                ->orWhere('phone', $cleanPhone)
                                ->first();
                            
                            if ($user) {
                                $tenantName = $user->name ?? 'Unknown';
                                $tenant = DB::table('tenants')->where('user_id', $user->id)->first();
                                if ($tenant) {
                                    $tenancy = DB::table('tenancies')
                                        ->where('tenant_id', $tenant->id)
                                        ->where('status', 'active')
                                        ->first();
                                    if ($tenancy && $tenancy->unit_id) {
                                        $unit = DB::table('units')->where('id', $tenancy->unit_id)->first();
                                        if ($unit) {
                                            $unitNumber = $unit->unit_number ?? 'N/A';
                                            if ($unit->property_id) {
                                                $property = DB::table('properties')->where('id', $unit->property_id)->first();
                                                $propertyName = $property ? $property->name : 'N/A';
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                
                // Parse provider_response for delivery details
                $network = '';
                $parts = '';
                $cost = '';
                $deliveredTime = '';
                $providerStatus = $recipient->provider_status ?? '';
                
                if ($recipient->provider_response) {
                    try {
                        $providerData = json_decode($recipient->provider_response, true);
                        if (is_array($providerData)) {
                            $network = $providerData['network'] ?? $providerData['provider'] ?? '';
                            $parts = $providerData['parts'] ?? $providerData['message_parts'] ?? '';
                            $cost = $providerData['cost'] ?? '';
                            $deliveredTime = $providerData['delivered_at'] ?? $providerData['delivered_time'] ?? '';
                        }
                    } catch (\Exception $e) {
                        // Not JSON, ignore
                    }
                }
                
                return (object) [
                    'id' => $recipient->id,
                    'tenant_id' => $recipient->tenant_id,
                    'phone_number' => $recipient->phone_number,
                    'message' => $recipient->message,
                    'status' => $recipient->status,
                    'sent_at' => $recipient->sent_at,
                    'error_message' => $recipient->error_message,
                    'provider_status' => $providerStatus,
                    'provider_response' => $recipient->provider_response,
                    'tenant_name' => $tenantName,
                    'unit_number' => $unitNumber,
                    'property_name' => $propertyName,
                    'network' => $network,
                    'parts' => $parts,
                    'cost' => $cost,
                    'delivered_time' => $deliveredTime,
                ];
            });
        
        return response()->json([
            'success' => true,
            'campaign' => $campaign,
            'recipients' => $recipients,
            'recipient_count' => $recipients->count()
        ]);
    } catch (\Exception $e) {
        Log::error('Campaign direct route error: ' . $e->getMessage());
        return response()->json(['error' => $e->getMessage()], 500);
    }
});




// ============================================
// PUBLIC ROUTES
// ============================================
Route::controller(App\Http\Controllers\HomeController::class)->group(function () {
    Route::get('/', 'index')->name('home');
    Route::get('/developers', 'developers')->name('home.developers');
    Route::get('/airbnb', 'airbnb')->name('home.airbnb');
    Route::get('/listings', 'listings')->name('home.listings');
    Route::get('/api', 'api')->name('home.api');
    Route::get('/credits', 'credits')->name('home.credits');
});

// The onboarding template for prospects (example rows only, no client data): linked from demo emails and the import page.
Route::get('/onboarding-template.xlsx', [App\Http\Controllers\PropertyOnboardingController::class, 'templateXlsx'])->middleware('throttle:30,1')->name('onboarding.template.public');
// One public listing's own page (shareable, indexed; built from ListingCatalog)
Route::get('/listings/{slug}', [App\Http\Controllers\HomeController::class, 'listing'])->where('slug', '[a-z0-9-]+')->name('home.listing');

// Answer-style guides for search engines and AI assistants (App\Support\Guides)
Route::get('/guides', [App\Http\Controllers\HomeController::class, 'guides'])->name('home.guides');
Route::get('/guides/{slug}', [App\Http\Controllers\HomeController::class, 'guide'])->where('slug', '[a-z0-9-]+')->name('home.guide');

// Search engines (sitemap, robots) and AI assistants (llms.txt)
Route::get('/sitemap.xml', [App\Http\Controllers\SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [App\Http\Controllers\SeoController::class, 'robots'])->name('robots');
Route::get('/llms.txt', [App\Http\Controllers\SeoController::class, 'llms'])->name('llms');

// First-party website analytics beacon (public/assets/js/track.js; CSRF exempt in bootstrap/app.php)
Route::post('/t', App\Http\Controllers\TrackController::class)->middleware('throttle:240,1,track')->name('track');

// Sales CRM > Website analytics (traffic, UTM campaigns, conversions, heatmap) for scharge staff
// scharge staff › App health (docs/APP_DATA.md)
Route::middleware(['auth', 'role:sysadmin'])->group(function () {
    Route::get('/admin/app', [App\Http\Controllers\Admin\AppHealthController::class, 'index'])->name('app-health.index');
    Route::post('/admin/app/errors/{id}/fixed', [App\Http\Controllers\Admin\AppHealthController::class, 'resolve'])->whereNumber('id')->name('app-health.resolve');
});

// scharge staff › Sign-in locations (docs/SIGN_IN_LOCATIONS.md)
Route::middleware(['auth', 'role:sysadmin|account_manager'])->get('/admin/sign-ins', [App\Http\Controllers\Admin\SignInController::class, 'index'])->name('sign-ins.index');

Route::middleware(['auth', 'role:sysadmin|account_manager'])->prefix('admin/website-analytics')->name('site-analytics.')
    ->controller(App\Http\Controllers\Admin\SiteAnalyticsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/heatmap', 'heatmap')->name('heatmap');
        Route::get('/clicks', 'clicks')->name('clicks');
    });

// Setup > Server security: VPS defense agent report (ops/defense-agent) for scharge sysadmins
Route::get('/admin/security', [App\Http\Controllers\Admin\ServerSecurityController::class, 'index'])
    ->middleware(['auth', 'role:sysadmin'])->name('server-security.index');

// Old static-site addresses (index.html, developers.html, ...) keep working.
Route::permanentRedirect('/index.html', '/');
foreach (['developers', 'airbnb', 'listings', 'api', 'credits'] as $page) {
    Route::permanentRedirect("/{$page}.html", "/{$page}");
}

// ============================================
// PUBLIC INVOICE PAYMENT ROUTES (No Auth Required)
// ============================================
Route::prefix('public')->name('public.')->group(function () {
    Route::get('/invoice/{invoice}', [PublicInvoiceController::class, 'show'])->name('invoice.show');
    Route::post('/invoice/{invoice}/pay', [PublicInvoiceController::class, 'pay'])->name('invoice.pay');
    Route::get('/invoice/{invoice}/status/{checkoutId}', [PublicInvoiceController::class, 'checkStatus'])->name('invoice.status');
});

// BnB hosts: public sign-up with their unit (website "Add my listing")
Route::middleware('guest')->group(function () {
    Route::get('/host/register', [App\Http\Controllers\HostController::class, 'create'])->name('host.register');
    Route::post('/host/register', [App\Http\Controllers\HostController::class, 'store'])->middleware('throttle:6,1,host-register')->name('host.store');
});
Route::get('/host/properties/search', [App\Http\Controllers\HostController::class, 'searchProperties'])->middleware('throttle:30,1,host-search')->name('host.properties.search');

// Sharet Africa webhooks (signed; CSRF exempt in bootstrap/app.php)
// A unit's private calendar link for Airbnb / Booking.com to import (dates only; token in the path).
Route::get('/calendar/units/{unit}/{token}', [App\Http\Controllers\BookingController::class, 'calendar'])->whereNumber('unit')->middleware('throttle:60,1,ical')->name('bookings.calendar');
// Integrations › Google Sheets & Calendar feeds: private read-only CSV / iCal links (token in the path).
Route::get('/feeds/{company}/{token}/{kind}', [App\Http\Controllers\FeedController::class, 'show'])->whereNumber('company')
    ->where('kind', 'payments\.csv|bills\.csv|arrears\.csv|tenants\.csv|calendar\.ics')->middleware('throttle:60,1,feeds')->name('feeds.show');

// Safaricom C2B: payments made straight to a company's paybill (App\Services\Rent\PaybillPayments).
Route::post('/webhooks/mpesa/c2b/{token}/validation', [App\Http\Controllers\PaybillWebhookController::class, 'validation'])->name('webhooks.c2b.validation');
Route::post('/webhooks/mpesa/c2b/{token}/confirmation', [App\Http\Controllers\PaybillWebhookController::class, 'confirmation'])->name('webhooks.c2b.confirmation');
Route::post('/webhooks/sharet', App\Http\Controllers\SharetWebhookController::class)->name('webhooks.sharet');

// Email Verification Routes
// Route::get('/email/verify', [VerificationController::class, 'notice'])->name('verification.notice');
// Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])->name('verification.verify');
// Route::post('/email/resend', [VerificationController::class, 'resend'])->name('verification.resend');

// ============================================
// AUTHENTICATION ROUTES
// ============================================
require __DIR__.'/auth.php';

// Social Login

// ============================================
// AUTHENTICATED ROUTES
// ============================================
Route::middleware(['auth'])->group(function () {

    // ============================================
    // ADMIN ROLES ROUTES
    // ============================================
    // Team & access: invite employees, give roles, switch logins off (Brevemaster pattern)
    Route::middleware('access:team')->group(function () {
        Route::get('/team', [App\Http\Controllers\TeamController::class, 'index'])->name('team.index');
        Route::post('/team', [App\Http\Controllers\TeamController::class, 'store'])->middleware('throttle:20,1,team-invite')->name('team.store');
        Route::put('/team/{user}', [App\Http\Controllers\TeamController::class, 'update'])->name('team.update');
        Route::delete('/team/{user}', [App\Http\Controllers\TeamController::class, 'destroy'])->name('team.destroy');
    });

    Route::prefix('roles')->name('roles.')->middleware(['role:sysadmin', 'access:system'])->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\RoleController::class, 'index'])->name('index');
        Route::get('/{role}', [App\Http\Controllers\Admin\RoleController::class, 'show'])->name('show');
        Route::post('/', [App\Http\Controllers\Admin\RoleController::class, 'store'])->name('store');
        Route::put('/{role}', [App\Http\Controllers\Admin\RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [App\Http\Controllers\Admin\RoleController::class, 'destroy'])->name('destroy');
        Route::get('/{role}/data', [App\Http\Controllers\Admin\RoleController::class, 'getRole'])->name('data');
    });

    // Route::resource('roles', App\Http\Controllers\Admin\RoleController::class);

    // ============================================
    // DASHBOARD
    // ============================================
    // Sidebar / header counts of what is waiting for this person (App\Support\SidebarBadges), re-read after page changes.
    Route::get('/sidebar/badges', fn () => response()->json(['badges' => \App\Support\SidebarBadges::for(auth()->user()), 'total' => \App\Support\SidebarBadges::total(auth()->user())]))
        ->middleware('throttle:120,1,sidebar-badges')->name('sidebar.badges');
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware(['verified'])
        ->name('dashboard');


    // ============================================
    // PROFILE ROUTES
    // ============================================
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'show'])->name('show');
        Route::get('/edit', [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
        Route::delete('/avatar', [ProfileController::class, 'deleteAvatar'])->name('delete-avatar');
        Route::put('/address', [ProfileController::class, 'updateAddress'])->name('address.update');
    });

    // ============================================
    // STATIC / DEMO PAGES (TailAdmin samples) - scharge staff only
    // ============================================
    Route::middleware('role:sysadmin')->group(function () {
        Route::get('/invoice', fn () => view('invoice'))->name('invoice');
        Route::get('/404', fn () => view('404'))->name('404');
        Route::get('/alerts', fn () => view('alerts'))->name('alerts');
        Route::get('/blank', fn () => view('blank'))->name('blank');
        Route::get('/form-elements', fn () => view('form-elements'))->name('form-elements');
        Route::get('/basic-tables', fn () => view('basic-tables'))->name('basic-tables');
        Route::get('/avatars', fn () => view('avatars'))->name('avatars');
        Route::get('/badge', fn () => view('badge'))->name('badge');
        Route::get('/buttons', fn () => view('buttons'))->name('buttons');
        Route::get('/images', fn () => view('images'))->name('images');
        Route::get('/videos', fn () => view('videos'))->name('videos');
        Route::get('/line-chart', fn () => view('line-chart'))->name('line-chart');
        Route::get('/bar-chart', fn () => view('bar-chart'))->name('bar-chart');
    });
    Route::get('/calendar', [App\Http\Controllers\CalendarController::class, 'index'])->name('calendar');
    Route::get('/calendar/events', [App\Http\Controllers\CalendarController::class, 'events'])->name('calendar.events');
    Route::get('/calendar/people', [App\Http\Controllers\CalendarController::class, 'people'])->name('calendar.people');
    Route::post('/calendar/meetings', [App\Http\Controllers\CalendarController::class, 'storeMeeting'])->name('calendar.meetings.store');
    Route::put('/calendar/meetings/{event}', [App\Http\Controllers\CalendarController::class, 'updateMeeting'])->name('calendar.meetings.update');
    Route::delete('/calendar/meetings/{event}', [App\Http\Controllers\CalendarController::class, 'destroyMeeting'])->name('calendar.meetings.destroy');

    // ============================================
    // SYSTEM ROUTES
    // ============================================
    Route::prefix('system')->name('system.')->middleware(['role:sysadmin', 'access:system'])->group(function () {
        Route::get('/', [SystemController::class, 'index'])->name('index');
        Route::put('/update', [SystemController::class, 'update'])->name('update');
        Route::get('/clear-cache', [SystemController::class, 'clearCache'])->name('clear-cache');
        Route::post('/toggle-maintenance', [SystemController::class, 'toggleMaintenance'])->name('toggle-maintenance');
        Route::get('/money', [App\Http\Controllers\MoneySettingsController::class, 'index'])->name('money');
        Route::post('/money', [App\Http\Controllers\MoneySettingsController::class, 'update'])->name('money.update');
        Route::post('/money/{company}/notice', [App\Http\Controllers\MoneySettingsController::class, 'notice'])->whereNumber('company')->middleware('throttle:20,60,money-notice')->name('money.notice');
        Route::post('/money/{company}/pricing', [App\Http\Controllers\MoneySettingsController::class, 'pricing'])->whereNumber('company')->name('money.pricing');
        Route::post('/money/{company}/cash', [App\Http\Controllers\MoneySettingsController::class, 'cash'])->whereNumber('company')->name('money.cash');
        Route::post('/money/{company}/move', [App\Http\Controllers\MoneySettingsController::class, 'move'])->whereNumber('company')->name('money.move');
    });

// ============================================
// ADMIN USER MANAGEMENT ROUTES
// ============================================
// Every user on scharge: sysadmins only (company admins manage their own people on /team).
Route::prefix('users')->name('admin.users.')->middleware(['access:team', 'role:sysadmin'])->group(function () {
    Route::post('/bulk', [App\Http\Controllers\Admin\UserController::class, 'bulk'])->name('bulk');
    Route::get('/export', [App\Http\Controllers\Admin\UserController::class, 'export'])->name('export');

    Route::resource('/', App\Http\Controllers\Admin\UserController::class)
        ->parameters(['' => 'user']);

    Route::post('/{user}/verify', [
        App\Http\Controllers\Admin\UserController::class,
        'verify'
    ])->name('verify');

    Route::post('/{user}/assign-company', [
        App\Http\Controllers\Admin\UserController::class,
        'assignCompany'
    ])->name('assign-company');

    Route::post('/{user}/suspend', [
        App\Http\Controllers\Admin\UserController::class,
        'suspend'
    ])->name('suspend');

    Route::post('/{user}/activate', [
        App\Http\Controllers\Admin\UserController::class,
        'activate'
    ])->name('activate');
});

    // ============================================
    // ADMIN ROLES ROUTES
    // ============================================
    Route::prefix('admin/roles')->name('admin.roles.')->middleware('role:sysadmin|admin|accountant')->group(function () {
        Route::get('/list', [App\Http\Controllers\Admin\UserController::class, 'getRoles'])->name('list');
    });

    // ============================================
    // API USERS ROUTES
    // ============================================
    Route::prefix('api/users')->name('api.users.')->middleware('role:sysadmin|admin|accountant|property_manager')->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\UserController::class, 'getUsers'])->name('index');
    });

    // ============================================
    // PROPERTY ROUTES
    // ============================================
    // Claiming a building already on scharge (approved by the account manager)
    Route::post('/property-claims', [App\Http\Controllers\PropertyClaimController::class, 'store'])->middleware('role:admin|property_manager')->name('property-claims.store');
    Route::middleware('role:sysadmin|account_manager')->group(function () {
        Route::get('/admin/property-claims', [App\Http\Controllers\PropertyClaimController::class, 'index'])->name('property-claims.index');
        Route::post('/admin/property-claims/{claim}/approve', [App\Http\Controllers\PropertyClaimController::class, 'approve'])->name('property-claims.approve');
        Route::post('/admin/property-claims/{claim}/reject', [App\Http\Controllers\PropertyClaimController::class, 'reject'])->name('property-claims.reject');
    });

    // BnB host's own area
    Route::middleware('role:bnb_host')->group(function () {
        Route::get('/host', [App\Http\Controllers\HostController::class, 'dashboard'])->name('host.dashboard');
        Route::post('/host/units', [App\Http\Controllers\HostController::class, 'addUnit'])->name('host.units.store');
    });

    // The company manual: what scharge offers and how, with progress from the company's data (App\Support\OnboardingGuide)
    // scharge's bills for this company; the one page open while an unpaid bill locks the company (App\Support\BillingLock).
    Route::get('/billing', [App\Http\Controllers\BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/package', [App\Http\Controllers\PackageController::class, 'save'])->middleware('throttle:10,1,billing-package')->name('billing.package');
    Route::post('/sharet/business', [App\Http\Controllers\SharetBusinessController::class, 'start'])->middleware('throttle:6,1,sharet-business')->name('sharet.business');
    Route::get('/billing/settlement', [App\Http\Controllers\SettlementAccountsController::class, 'show'])->name('billing.settlement');
    Route::post('/billing/settlement/accounts', [App\Http\Controllers\SettlementAccountsController::class, 'saveAccount'])->middleware('throttle:30,1,settlement-accounts')->name('billing.settlement.account');
    Route::post('/billing/settlement/accounts/{account}/delete', [App\Http\Controllers\SettlementAccountsController::class, 'deleteAccount'])->whereNumber('account')->name('billing.settlement.account.delete');
    Route::post('/billing/settlement/routes', [App\Http\Controllers\SettlementAccountsController::class, 'saveRoutes'])->middleware('throttle:30,1,settlement-accounts')->name('billing.settlement.routes');
    Route::post('/billing/ai-seats', [App\Http\Controllers\BillingController::class, 'aiSeats'])->name('billing.ai-seats');
    Route::post('/billing/advance', [App\Http\Controllers\BillingController::class, 'requestAdvance'])->middleware('throttle:5,60,billing-advance')->name('billing.advance');
    Route::post('/billing/settle-now', [App\Http\Controllers\BillingController::class, 'settleNow'])->middleware('throttle:3,60,billing-settle-now')->name('billing.settle-now');
    Route::get('/billing/{invoice}', [App\Http\Controllers\BillingController::class, 'show'])->whereNumber('invoice')->name('billing.invoice');
    Route::get('/billing/{invoice}/pdf', [App\Http\Controllers\BillingController::class, 'pdf'])->whereNumber('invoice')->name('billing.invoice.pdf');
    Route::post('/billing/{invoice}/vat', [App\Http\Controllers\BillingController::class, 'toggleVat'])->whereNumber('invoice')->middleware('role:sysadmin')->name('billing.invoice.vat');
    Route::post('/billing/{invoice}/pay/sharet', [App\Http\Controllers\BillingController::class, 'paySharet'])->whereNumber('invoice')->middleware('throttle:10,1')->name('billing.pay.sharet');
    Route::post('/billing/{invoice}/pay/wallet', [App\Http\Controllers\BillingController::class, 'payWallet'])->whereNumber('invoice')->middleware('throttle:10,1')->name('billing.pay.wallet');

    Route::get('/guide', [App\Http\Controllers\OnboardingGuideController::class, 'show'])->name('guide');
    Route::post('/guide/mark', [App\Http\Controllers\OnboardingGuideController::class, 'mark'])->middleware('role:admin|property_manager')->name('guide.mark');
    Route::post('/guide/visibility', [App\Http\Controllers\OnboardingGuideController::class, 'visibility'])->middleware('role:admin|property_manager')->name('guide.visibility');
    Route::post('/guide/tenant-list', [App\Http\Controllers\OnboardingGuideController::class, 'tenantList'])->middleware(['role:admin|property_manager', 'throttle:6,10,tenant-list'])->name('guide.tenant-list');

    // Onboarding from the CSV template (one row per unit; matches existing buildings and units, dry run first)
    Route::middleware('role:sysadmin|account_manager|admin|property_manager|bnb_host')->group(function () {
        Route::get('/properties/onboard', [App\Http\Controllers\PropertyOnboardingController::class, 'create'])->name('properties.onboard');
        Route::get('/properties/onboard/template.csv', [App\Http\Controllers\PropertyOnboardingController::class, 'template'])->name('properties.onboard.template');
        Route::get('/properties/onboard/template.xlsx', [App\Http\Controllers\PropertyOnboardingController::class, 'templateXlsx'])->name('properties.onboard.template.xlsx');
        Route::post('/properties/onboard/preview', [App\Http\Controllers\PropertyOnboardingController::class, 'preview'])->middleware('throttle:20,1,onboard-preview')->name('properties.onboard.preview');
        Route::post('/properties/onboard/confirm', [App\Http\Controllers\PropertyOnboardingController::class, 'confirm'])->middleware('throttle:10,1,onboard-confirm')->name('properties.onboard.confirm');
        Route::post('/properties/onboard/cancel', [App\Http\Controllers\PropertyOnboardingController::class, 'cancel'])->name('properties.onboard.cancel');
    });
    Route::patch('/properties/{property}/listing', [PropertyController::class, 'listing'])->name('properties.listing')->middleware('access:properties');
    // Agents: a landlord gives an agency a property; the agency's agents work on it from /agent.
    Route::post('/properties/{property}/agents', [App\Http\Controllers\PropertyAgentController::class, 'store'])->name('properties.agents.store')->middleware('access:properties');
    Route::delete('/properties/{property}/agents/{grant}', [App\Http\Controllers\PropertyAgentController::class, 'destroy'])->name('properties.agents.destroy')->middleware('access:properties');
    Route::get('/agent', [App\Http\Controllers\AgentController::class, 'index'])->name('agent.dashboard');
    Route::get('/agent/properties/{property}', [App\Http\Controllers\AgentController::class, 'show'])->name('agent.properties.show');
    Route::patch('/agent/properties/{property}/listing', [App\Http\Controllers\AgentController::class, 'listing'])->name('agent.properties.listing');
    Route::resource('properties', PropertyController::class)->except(['create', 'edit'])->middleware('access:properties');
    // Old links and bookmarks from before the Estate -> Property rename.
    Route::get('/estates/{rest?}', fn (?string $rest = null) => redirect('/properties'.($rest ? '/'.$rest : ''), 301))->where('rest', '.*');

    // ============================================
    // UNIT ROUTES
    // ============================================
    Route::resource('units', UnitController::class)->except(['create'])->middleware('access:properties');
    Route::get('/units/{unit}/photos', [App\Http\Controllers\UnitPhotoController::class, 'index'])->name('units.photos.index')->middleware('access:properties');
    Route::post('/units/{unit}/photos', [App\Http\Controllers\UnitPhotoController::class, 'store'])->name('units.photos.store')->middleware('access:properties');
    Route::delete('/units/{unit}/photos/{photo}', [App\Http\Controllers\UnitPhotoController::class, 'destroy'])->name('units.photos.destroy')->middleware('access:properties');
    Route::put('/units/{unit}/water-reading', [UnitController::class, 'updateWaterReading'])->name('units.water-reading.update')->middleware('access:properties');
    Route::get('/units/{unit}/meter-reading-data', [UnitController::class, 'getMeterReadingData'])->name('units.meter-reading-data')->middleware('access:properties');

    // ============================================
    // EXPENSE ROUTES
    // ============================================
    Route::resource('expenses', ExpenseController::class)->except(['create', 'show', 'edit'])->middleware('access:expenses');
    Route::resource('expense-categories', ExpenseCategoryController::class)->except(['index', 'create', 'show', 'edit'])->middleware('access:expenses');
    Route::resource('payees', PayeeController::class)->except(['create', 'edit'])->middleware('access:expenses');
    // Service-charge budgets per building and year (BudgetController)
    Route::get('/budgets', [App\Http\Controllers\BudgetController::class, 'index'])->name('budgets.index')->middleware('access:expenses');
    Route::post('/budgets', [App\Http\Controllers\BudgetController::class, 'store'])->name('budgets.store')->middleware('access:expenses');
    Route::put('/budgets/{budget}', [App\Http\Controllers\BudgetController::class, 'update'])->whereNumber('budget')->name('budgets.update')->middleware('access:expenses');
    Route::get('/budgets/{budget}/statement', [App\Http\Controllers\BudgetController::class, 'statement'])->whereNumber('budget')->name('budgets.statement')->middleware('access:expenses');

    // ============================================
    // TENANT ROUTES
    // ============================================
    Route::resource('tenants', TenantController::class)->except(['create'])->middleware('access:tenants');
    Route::post('/tenants/bulk-store', [TenantController::class, 'bulkStore'])->name('tenants.bulkStore')->middleware('access:tenants');
    Route::post('/tenants/{tenant}/invoices', [TenantController::class, 'storeInvoice'])->name('tenants.store.invoice')->middleware('access:tenants');
    Route::post('/tenants/{tenant}/payments', [TenantController::class, 'storePayment'])->name('tenants.store.payment')->middleware('access:tenants');

    // ============================================
    // TENANCY ROUTES
    // ============================================
    Route::resource('tenancies', TenancyController::class)->middleware('access:tenants');
    Route::get('/tenancies/{tenancy}/invoice-data', [InvoiceController::class, 'getInvoiceData'])->name('tenancies.invoice-data')->middleware('access:invoices');
    Route::get('/tenancies/{tenancy}/check-invoice-status', [InvoiceController::class, 'checkInvoiceGenerationStatus'])->name('tenancies.check-invoice-status')->middleware('access:invoices');
    Route::post('/tenancies/{tenancy}/force-invoice', [InvoiceController::class, 'forceGenerateInvoice'])->name('tenancies.force-invoice')->middleware('access:invoices');
    Route::get('/tenancies/{tenancy}/billing-history', [InvoiceController::class, 'getBillingHistory'])->name('tenancies.billing-history')->middleware('access:invoices');
    Route::post('/tenancies/{tenancy}/generate-missing-invoices', [InvoiceController::class, 'generateMissingInvoices'])->name('tenancies.generate-missing-invoices')->middleware('access:invoices');
    Route::post('/tenancies/{tenancy}/invoices/bulk-missing', [InvoiceController::class, 'generateMissingInvoicesBulk'])->name('tenancies.invoices.bulk-missing')->middleware('access:invoices');
    Route::post('/tenancies/{tenancy}/payments', [PaymentController::class, 'store'])->name('tenancies.payments.store')->middleware('access:payments');

    // ============================================
    // INVOICE ROUTES
    // ============================================
    Route::resource('invoices', InvoiceController::class)->except(['create'])->middleware('access:invoices');
    // PDFs (Brevemaster sheet format): the company's staff, or the tenant the invoice belongs to
    Route::get('/invoices/{id}/pdf', [App\Http\Controllers\DocumentController::class, 'invoice'])->whereNumber('id')->name('invoices.pdf');
    Route::get('/payments/{id}/receipt', [App\Http\Controllers\DocumentController::class, 'receipt'])->whereNumber('id')->name('payments.receipt');
    Route::post('/invoices/{invoice}/pay-link', App\Http\Controllers\InvoicePayLinkController::class)
        ->middleware('role:sysadmin|admin|accountant|property_manager')->name('invoices.pay-link');
    // Claude assistant: drafts wait here for a person to send (docs/ASSISTANT.md).
    Route::middleware('role:sysadmin|account_manager|admin|accountant|property_manager')->middleware(App\Http\Middleware\AiSeat::class)->prefix('assistant')->name('assistant.')->controller(App\Http\Controllers\AssistantController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/run', 'run')->middleware('throttle:6,1,assistant-run')->name('run');
        Route::post('/{id}/send', 'send')->whereNumber('id')->middleware('throttle:60,1,assistant-send')->name('send');
        Route::post('/{id}/discard', 'discard')->whereNumber('id')->name('discard');
        Route::post('/{id}/redraft', 'redraft')->whereNumber('id')->middleware('throttle:20,1,assistant-redraft')->name('redraft');
    });
    // Bank statement import (Integrations › Bank statement import; docs/INTEGRATIONS.md).
    Route::middleware('role:sysadmin|admin|accountant|property_manager')->prefix('bank-import')->name('bank-import.')->controller(App\Http\Controllers\BankImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1,bank-import')->name('store');
        Route::post('/{line}/post', 'post')->whereNumber('line')->name('post');
        Route::post('/{line}/ignore', 'ignore')->whereNumber('line')->name('ignore');
    });

    // ============================================
    // SETTINGS: INTEGRATIONS & API KEYS (Sharet-style pages)
    // ============================================
    Route::middleware('access:settings')->group(function () {
        Route::get('/integrations', [App\Http\Controllers\IntegrationController::class, 'index'])->name('integrations.index');
        // White label & data (docs/WHITE_LABEL.md)
        Route::get('/settings/white-label', [App\Http\Controllers\BrandController::class, 'edit'])->name('brand.edit');
        Route::post('/settings/white-label', [App\Http\Controllers\BrandController::class, 'update'])->name('brand.update');
        Route::post('/settings/white-label/remove', [App\Http\Controllers\BrandController::class, 'destroy'])->name('brand.destroy');
        Route::post('/settings/currency', [App\Http\Controllers\BrandController::class, 'currency'])->name('brand.currency');
        Route::get('/settings/white-label/export', [App\Http\Controllers\BrandController::class, 'export'])->middleware('throttle:6,1,brand-export')->name('brand.export');
        Route::get('/settings/data-agreement', [App\Http\Controllers\AgreementController::class, 'show'])->name('dpa.show');
        Route::post('/settings/data-agreement', [App\Http\Controllers\AgreementController::class, 'accept'])->name('dpa.accept');
        // Hosted company website (docs/COMPANY_WEBSITE.md)
        Route::get('/settings/website', [App\Http\Controllers\WebsiteController::class, 'index'])->name('website.index');
        Route::post('/settings/website/start', [App\Http\Controllers\WebsiteController::class, 'start'])->name('website.start');
        Route::post('/settings/website/pages', [App\Http\Controllers\WebsiteController::class, 'store'])->name('website.store');
        Route::get('/settings/website/pages/{page}', [App\Http\Controllers\WebsiteController::class, 'edit'])->name('website.edit');
        Route::post('/settings/website/pages/{page}', [App\Http\Controllers\WebsiteController::class, 'update'])->name('website.update');
        Route::get('/settings/website/pages/{page}/preview', [App\Http\Controllers\WebsiteController::class, 'preview'])->name('website.preview');
        Route::post('/settings/website/pages/{page}/delete', [App\Http\Controllers\WebsiteController::class, 'destroy'])->name('website.destroy');
        Route::get('/integrations/sharet/connected', [App\Http\Controllers\IntegrationController::class, 'connected'])->name('integrations.connected');
        Route::post('/integrations/sharet_payouts/connect', [App\Http\Controllers\IntegrationController::class, 'connect'])->name('integrations.connect');
        Route::put('/integrations/{provider}', [App\Http\Controllers\IntegrationController::class, 'update'])->name('integrations.update');
        Route::patch('/integrations/{provider}/toggle', [App\Http\Controllers\IntegrationController::class, 'toggle'])->name('integrations.toggle');
        Route::post('/integrations/{provider}/test', [App\Http\Controllers\IntegrationController::class, 'test'])->name('integrations.test');
        Route::get('/integrations/oauth/{provider}/callback', [App\Http\Controllers\IntegrationController::class, 'oauthCallback'])->whereIn('provider', ['quickbooks', 'xero', 'zoho_books'])->name('integrations.oauth.callback');
        Route::post('/integrations/{provider}/file/{field}', [App\Http\Controllers\IntegrationController::class, 'upload'])->middleware('throttle:10,1,integration-upload')->name('integrations.upload');
        Route::get('/integrations/{provider}/template/{field}', [App\Http\Controllers\IntegrationController::class, 'template'])->name('integrations.template');
        Route::get('/integrations/{provider}/connect', [App\Http\Controllers\IntegrationController::class, 'oauthStart'])->whereIn('provider', ['quickbooks', 'xero', 'zoho_books'])->name('integrations.oauth.start');
        Route::delete('/integrations/{provider}', [App\Http\Controllers\IntegrationController::class, 'destroy'])->name('integrations.destroy');

        Route::get('/api-keys', [App\Http\Controllers\ApiKeyController::class, 'index'])->name('api-keys.index');
        Route::post('/api-keys', [App\Http\Controllers\ApiKeyController::class, 'store'])->name('api-keys.store');
        Route::patch('/api-keys/{id}/settings', [App\Http\Controllers\ApiKeyController::class, 'settings'])->whereNumber('id');
        Route::patch('/api-keys/{id}/toggle', [App\Http\Controllers\ApiKeyController::class, 'toggle'])->whereNumber('id');
        Route::post('/api-keys/{id}/rotate', [App\Http\Controllers\ApiKeyController::class, 'rotate'])->whereNumber('id');
        Route::delete('/api-keys/{id}', [App\Http\Controllers\ApiKeyController::class, 'destroy'])->whereNumber('id');
    });

    // Invoice generation routes
    Route::post('/invoices/generate/single', [InvoiceController::class, 'generateSingleInvoice'])->name('invoices.generate.single')->middleware('access:invoices');
    Route::post('/invoices/generate/all', [InvoiceController::class, 'generateAllInvoices'])->name('invoices.generate.all')->middleware('access:invoices');

    // Invoice payment routes
    Route::post('/invoices/payments', [InvoiceController::class, 'processPayment'])->name('invoices.payments.store')->middleware('access:invoices');

    // Bulk invoice operations
    Route::post('/invoices/bulk-create', [InvoiceController::class, 'bulkCreate'])->name('invoices.bulk.create')->middleware('access:invoices');
    Route::post('/invoices/check-existing', [InvoiceController::class, 'checkExistingInvoices'])->name('invoices.check.existing')->middleware('access:invoices');
    Route::post('/invoices/resolve-duplicates', [InvoiceController::class, 'resolveDuplicates'])->name('invoices.resolve-duplicates')->middleware('access:invoices');
    Route::post('/invoices/bulk-reconcile', [InvoiceController::class, 'bulkReconcileWaterCharges'])->name('invoices.bulk-reconcile')->middleware('access:invoices');

    // Invoice data routes
    Route::get('/invoices/{invoice}/edit-data', [InvoiceController::class, 'getInvoiceForEditing'])->name('invoices.edit-data')->middleware('access:invoices');
    Route::get('/invoices/{invoice}/details', [InvoiceController::class, 'getInvoiceDetails'])->name('invoices.details')->middleware('access:invoices');

    // Invoice item routes - MAIN (using the prefix group)
    Route::prefix('invoices/{invoice}')->middleware('access:invoices')->group(function () {
        // CRUD operations for invoice items
        Route::post('/items', [InvoiceController::class, 'addItemToInvoice'])->name('invoices.items.store');
        Route::put('/items/{item}', [InvoiceController::class, 'updateInvoiceItem'])->name('invoices.items.update');
        Route::delete('/items/{item}', [InvoiceController::class, 'removeInvoiceItem'])->name('invoices.items.destroy');
    });

    // Tenancy-specific invoice routes
    Route::prefix('tenancies/{tenancy}')->name('tenancies.')->middleware('access:invoices')->group(function () {
        Route::post('/invoices', [InvoiceController::class, 'storeForTenancy'])->name('invoices.store');
        Route::get('/invoices', [InvoiceController::class, 'indexForTenancy'])->name('invoices.index');
    });

    // ============================================
    // PAYMENT ROUTES
    // ============================================
    Route::resource('payments', PaymentController::class)->except(['create', 'edit'])->middleware('access:payments');

    // KYC: verify a landlord business (docs/ONBOARDING.md). Company admins; scharge staff with ?company=ID.
    Route::prefix('settings/verify')->name('kyc.')->group(function () {
        Route::get('/', [App\Http\Controllers\KycController::class, 'show'])->name('show');
        Route::post('/upload', [App\Http\Controllers\KycController::class, 'upload'])->middleware('throttle:20,1,kyc-upload')->name('upload');
        Route::post('/', [App\Http\Controllers\KycController::class, 'update'])->name('update');
        Route::get('/documents/{document}', [App\Http\Controllers\KycController::class, 'file'])->name('file');
        Route::post('/documents/{document}/read', [App\Http\Controllers\KycController::class, 'reread'])->middleware('throttle:10,1,kyc-reread')->name('reread');
        Route::post('/documents/{document}/remove', [App\Http\Controllers\KycController::class, 'destroy'])->name('destroy');
    });
    Route::get('/admin/website-approvals', [App\Http\Controllers\WebsiteReviewController::class, 'index'])->name('website.review.index');
    Route::post('/admin/website-approvals/{page}', [App\Http\Controllers\WebsiteReviewController::class, 'decide'])->name('website.review.decide');
    Route::prefix('admin/kyc')->name('kyc.review.')->group(function () {
        Route::get('/', [App\Http\Controllers\KycReviewController::class, 'index'])->name('index');
        Route::get('/{kyc}', [App\Http\Controllers\KycReviewController::class, 'show'])->name('show');
        Route::post('/{kyc}', [App\Http\Controllers\KycReviewController::class, 'decide'])->name('decide');
    });

    // Renter demand heatmaps: free for every landlord; scharge staff see the same at /admin/demand (docs/RENTER_DEMAND.md).
    Route::get('/demand', [App\Http\Controllers\DemandController::class, 'index'])->middleware('access:properties')->name('demand.index');
    Route::get('/admin/demand', [App\Http\Controllers\DemandController::class, 'index'])->middleware('role:sysadmin|account_manager')->name('demand.admin');

    // Enquiries for this landlord's listings (docs/ONBOARDING.md).
    Route::middleware('access:properties')->group(function () {
        Route::get('/enquiries', [App\Http\Controllers\EnquiryController::class, 'index'])->name('enquiries.index');
        Route::post('/enquiries/{enquiry}', [App\Http\Controllers\EnquiryController::class, 'update'])->name('enquiries.update');
    });

    // Bookings for short-stay units, and channel sync (docs/BOOKINGS.md).
    Route::middleware('access:properties')->prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [App\Http\Controllers\BookingController::class, 'index'])->name('index');
        Route::post('/', [App\Http\Controllers\BookingController::class, 'store'])->name('store');
        Route::post('/{booking}/cancel', [App\Http\Controllers\BookingController::class, 'cancel'])->name('cancel');
        Route::post('/units/{unit}/channels', [App\Http\Controllers\BookingController::class, 'saveChannel'])->name('channels.save');
        Route::post('/channels/{channel}/remove', [App\Http\Controllers\BookingController::class, 'removeChannel'])->name('channels.remove');
    });

    // Rent collection: paybill payments to match, bill/reminder messages, paused tenants (docs/RENT_AUTOMATION.md).
    Route::middleware('access:payments')->prefix('rent')->name('rent.')->group(function () {
        Route::get('/', [App\Http\Controllers\RentCollectionController::class, 'index'])->name('index');
        Route::post('/paybill/{payment}/assign', [App\Http\Controllers\RentCollectionController::class, 'assign'])->name('paybill.assign');
        Route::post('/paybill/{payment}/ignore', [App\Http\Controllers\RentCollectionController::class, 'ignore'])->name('paybill.ignore');
        Route::post('/messages/{message}/retry', [App\Http\Controllers\RentCollectionController::class, 'retry'])->name('messages.retry');
        Route::post('/pause', [App\Http\Controllers\RentCollectionController::class, 'pause'])->name('pause');
        Route::post('/paused/{hold}/resume', [App\Http\Controllers\RentCollectionController::class, 'resume'])->name('resume');
        Route::post('/resend-links', [App\Http\Controllers\RentCollectionController::class, 'resendLinks'])->name('resend-links');
    });
    Route::get('/payments/tenant/{tenantId}/invoices', [PaymentController::class, 'getTenantInvoices'])->name('payments.tenant.invoices')->middleware('access:payments');

    // ============================================
    // WATER READING ROUTES
    // ============================================
    Route::prefix('water')->name('water.')->middleware('access:water')->group(function () {
        Route::get('/', [WaterReadingController::class, 'index'])->name('index');
        Route::post('/readings', [WaterReadingController::class, 'store'])->name('readings.store');
        Route::post('/readings/bulk', [WaterReadingController::class, 'storeBulk'])->name('readings.bulk');
        Route::post('/readings/bulk-matrix', [WaterReadingController::class, 'storeBulkMatrix'])->name('readings.bulk-matrix');
        Route::post('/readings/multi-month', [WaterReadingController::class, 'storeMultiMonth'])->name('readings.multi-month');
        Route::put('/readings/{reading}/reconcile', [WaterReadingController::class, 'reconcile'])->name('readings.reconcile');
        Route::get('/last-reading/{unitId}', [WaterReadingController::class, 'getLastReading']);
        Route::get('/unit-history/{unitId}', [WaterReadingController::class, 'getUnitWaterHistory']);
        Route::get('/unit/{unit}/statement', [WaterReadingController::class, 'statement'])->name('statement');
        Route::get('/unit/{unit}/readings', [WaterReadingController::class, 'getUnitReadings']);
        Route::post('/report', [WaterReadingController::class, 'generateReport']);
        Route::get('/api/readings/bulk', [WaterReadingController::class, 'getBulkReadings']);
        Route::get('/api/unit-readings/{unitId}', [WaterReadingController::class, 'getUnitReadingsForMonthRange']);
        Route::post('/unit/{unit}/auto-fill', [WaterReadingController::class, 'autoFillMissingMonths'])->name('unit.auto-fill');
        Route::post('/property/auto-fill', [WaterReadingController::class, 'autoFillProperty'])->name('property.auto-fill');
    });

    Route::get('/api/units/with-water-readings', [WaterReadingController::class, 'getUnitsWithWaterReadings'])->name('api.units.with-water-readings')->middleware('access:water');

    // Meter Reader specific routes
    Route::middleware(['access:water'])->group(function () {
        Route::redirect('/meter-readings', '/water')->name('meter-readings.index');
        // Water reports: the Reports tab on the Water page (and the Water section of /reports).
        Route::redirect('/meter-readings/reports', '/water?tab=reports')->name('meter-readings.reports');
        Route::redirect('/water/reports', '/water?tab=reports')->name('water.reports');
    });

    // ============================================
    // CLEANING ROUTES
    // ============================================
    Route::middleware(['role:sysadmin|admin|property_manager|cleaning_staff'])->group(function () {
    });

    // ============================================
    // MAINTENANCE ROUTES
    // ============================================
    Route::resource('maintenance', MaintenanceController::class)->except(['create', 'destroy'])->middleware('access:maintenance');
    Route::get('/maintenance/unit/{unit}/history', [MaintenanceController::class, 'getUnitHistory'])->name('maintenance.unit.history')->middleware('access:maintenance');
    Route::get('/maintenance/{id}/json', [MaintenanceController::class, 'showJson'])->name('maintenance.show.json')->middleware('access:maintenance');
    Route::get('/tenant/maintenance', [MaintenanceController::class, 'tenantRequests'])->name('tenant.maintenance');
    Route::get('/maintenance/{maintenance}/edit-data', [MaintenanceController::class, 'getEditData'])->name('maintenance.edit-data')->middleware('access:maintenance');

    // Maintenance Staff routes
    Route::middleware(['access:maintenance'])->group(function () {
    });

    // ============================================
    // STAFF ROUTES
    // ============================================
    Route::resource('staff', StaffController::class)->except(['edit', 'update'])->middleware('access:team')->middleware('role:sysadmin|admin|accountant');
    Route::post('/admin/staff/quick-update/{id}', [StaffController::class, 'quickUpdate'])->whereNumber('id')->middleware(['access:team', 'role:sysadmin|admin|accountant'])->name('staff.quick-update');

    // ============================================
    // Staff can make someone confirm their email again (KYC done badly before).
    Route::post('/users/{user}/reverify-email', App\Http\Controllers\EmailReverifyController::class)->middleware('throttle:30,1,email-reverify')->name('users.reverify-email');

    // Confirm email with a one-time code (KYC). App\Http\Middleware\EnsureEmailConfirmed sends people here.
    Route::prefix('confirm-email')->name('email-code.')->controller(\App\Http\Controllers\Auth\EmailCodeController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'verify')->middleware('throttle:10,1,otp-verify')->name('verify');
        Route::post('/resend', 'resend')->middleware('throttle:5,1,otp-resend')->name('resend');
        Route::post('/change', 'change')->middleware('throttle:5,1,otp-change')->name('change');
    });

    // Staff two-step sign-in (App\Support\TwoFactor). App\Http\Middleware\StaffTwoFactor sends staff here.
    Route::prefix('two-factor')->name('two-factor.')->controller(\App\Http\Controllers\Auth\TwoFactorController::class)->group(function () {
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/setup', 'confirm')->middleware('throttle:10,1,2fa-setup')->name('confirm');
        Route::get('/', 'challenge')->name('challenge');
        Route::post('/', 'verify')->middleware('throttle:10,1,2fa-verify')->name('verify');
        Route::post('/send', 'send')->middleware('throttle:3,10,2fa-send')->name('send');
    });
    Route::post('/users/{user}/two-factor/reset', [\App\Http\Controllers\Auth\TwoFactorController::class, 'reset'])->middleware('role:sysadmin')->name('users.two-factor.reset');

    // Self-serve activation: a sign-up with no business sets one up (pending page form).
    Route::post('/account/activate', [\App\Http\Controllers\Auth\AccountActivationController::class, 'store'])->middleware('throttle:10,1,account-activate')->name('account.activate');

    // Header search (Breve-style quick switcher)
    Route::get('/search', \App\Http\Controllers\SearchController::class)->middleware('throttle:120,1,search')->name('search');

    // REPORT ROUTES
    // ============================================
    Route::prefix('reports')->name('reports.')->middleware('role:sysadmin|admin|accountant|property_manager|account_manager')->middleware('access:reports')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/export', [ReportController::class, 'export'])->name('export');
        Route::get('/financial', [ReportController::class, 'legacy'])->name('financial');
        Route::get('/invoices', [ReportController::class, 'legacy'])->name('invoices');
        Route::get('/payments', [ReportController::class, 'legacy'])->name('payments');
    });

    // ============================================
    // WALLET MODULE ROUTES - COMPLETE
    // ============================================
    
    // ===== TENANT / CUSTOMER WALLET ROUTES =====
    Route::prefix('wallet')->name('wallet.')->group(function () {
        Route::get('/', [App\Modules\Payments\Controllers\WalletController::class, 'index'])->name('index');
        Route::post('/withdraw', [App\Modules\Payments\Controllers\WalletController::class, 'withdraw'])->name('withdraw');
        Route::post('/transfer', [App\Modules\Payments\Controllers\WalletController::class, 'transfer'])->name('transfer');
        Route::get('/transactions/export', [App\Modules\Payments\Controllers\WalletController::class, 'exportTransactions'])->name('transactions.export');
    });
    
    // ===== API WALLET ROUTES (AJAX) =====
    Route::prefix('api/wallet')->name('api.wallet.')->group(function () {
        Route::get('/balance', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetBalance'])->name('balance');
        Route::get('/tenant-details', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetTenantDetails'])->name('tenant-details');
        Route::get('/transactions', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetTransactions'])->name('transactions');
        Route::get('/statement', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetStatement'])->name('statement');
        Route::post('/deposit', [App\Modules\Payments\Controllers\WalletController::class, 'apiDeposit'])->name('deposit');
        Route::get('/pending-deposits', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetPendingDeposits'])->name('pending-deposits');
        Route::post('/approve-deposit/{transactionId}', [App\Modules\Payments\Controllers\WalletController::class, 'apiApproveDeposit'])->name('approve-deposit');
        Route::post('/reject-deposit/{transactionId}', [App\Modules\Payments\Controllers\WalletController::class, 'apiRejectDeposit'])->name('reject-deposit');
        Route::post('/transfer', [App\Modules\Payments\Controllers\WalletController::class, 'apiTransfer'])->name('transfer');
        Route::get('/pending-invoices', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetPendingInvoices'])->name('pending-invoices');
        Route::post('/pay-invoice/{invoiceId}', [App\Modules\Payments\Controllers\WalletController::class, 'apiPayInvoice'])->name('pay-invoice');
        Route::post('/pay-multiple', [App\Modules\Payments\Controllers\WalletController::class, 'apiPayMultipleInvoices'])->name('pay-multiple');
        Route::get('/invoice/{invoice}/details', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetInvoiceDetails'])->name('invoice.details');
        Route::post('/verify-pin', [App\Modules\Payments\Controllers\WalletController::class, 'verifyPin'])->name('verify-pin');
    });
    
    // ===== ADMIN WALLET MANAGEMENT ROUTES =====
    Route::prefix('admin/wallets')->name('admin.wallets.')->middleware('role:sysadmin|admin|accountant')->group(function () {
        Route::get('/', [App\Modules\Payments\Controllers\WalletController::class, 'index'])->name('index');
    });

    // ===== TENANT WALLET WEB ROUTES (form submissions) =====
    Route::prefix('wallet')->name('tenant.wallet.')->group(function () {
        Route::post('/withdraw', [App\Modules\Payments\Controllers\WalletController::class, 'withdraw'])->name('withdraw');
        Route::post('/transfer', [App\Modules\Payments\Controllers\WalletController::class, 'transfer'])->name('transfer');
        Route::post('/pay-invoice/{invoiceId}', [App\Modules\Payments\Controllers\WalletController::class, 'payInvoiceForm'])->name('pay-invoice');
        Route::get('/transactions/export', [App\Modules\Payments\Controllers\WalletController::class, 'exportTransactions'])->name('transactions.export');
    });

    // ============================================
    // SUBSCRIPTION MODULE ROUTES - Admin Section
    // ============================================
    Route::prefix('admin/subscriptions')->name('admin.subscriptions.')->middleware('role:sysadmin|account_manager')->group(function () {
        Route::resource('plans', SubscriptionController::class)
            ->parameters(['plans' => 'plan'])
            ->only(['index', 'show', 'store', 'update', 'destroy']);
        
        Route::get('/', [SubscriptionController::class, 'index'])->name('index');
        Route::get('/company/{company}/dashboard', [SubscriptionController::class, 'companyShow'])->name('company.dashboard');
        Route::put('/plans/{plan}/features', [SubscriptionController::class, 'updateFeatures'])->name('plans.features');
        Route::put('/plans/{plan}/modules', [App\Http\Controllers\Admin\CompanyModuleController::class, 'plan'])->whereNumber('plan')->middleware('role:sysadmin')->name('plans.modules');
        Route::get('/api/plans/{plan}/available-companies', [SubscriptionController::class, 'getAvailableCompanies'])->name('api.plans.available-companies');
        Route::post('/plans/{plan}/assign-companies', [SubscriptionController::class, 'assignCompanies'])->name('plans.assign-companies');
        Route::get('/api/users', [SubscriptionController::class, 'getUsers'])->name('api.users');
        Route::get('/api/counties', [SubscriptionController::class, 'getCounties'])->name('api.counties');
        Route::get('/api/subcounties', [SubscriptionController::class, 'getSubcounties'])->name('api.subcounties');
        Route::get('/api/subcounties/{countyId}', [SubscriptionController::class, 'getSubcountiesByCounty'])->name('api.subcounties.by-county');
        Route::get('/api/properties', [SubscriptionController::class, 'getProperties'])->name('api.properties');
        Route::get('/api/managers/{manager}', [SubscriptionController::class, 'getManager'])->name('api.manager');
        Route::post('/plans/{plan}/managers', [SubscriptionController::class, 'assignManager'])->name('plans.managers.assign');
        Route::put('/managers/{manager}', [SubscriptionController::class, 'updateManager'])->name('managers.update');
        Route::delete('/plans/{plan}/managers/{manager}', [SubscriptionController::class, 'removeManager'])->name('plans.managers.remove');
        Route::get('/api/companies', [SubscriptionController::class, 'getCompanies'])->name('api.companies');
        Route::get('/api/invoices/{invoice}', [SubscriptionController::class, 'getInvoice'])->name('api.invoice');
        Route::post('/plans/{plan}/invoices', [SubscriptionController::class, 'generateInvoice'])->name('plans.invoices.generate');
        Route::put('/invoices/{invoice}', [SubscriptionController::class, 'updateInvoice'])->name('invoices.update')->middleware('access:invoices');
        Route::post('/invoices/{invoice}/mark-paid', [SubscriptionController::class, 'markInvoicePaid'])->name('invoices.mark-paid')->middleware('access:invoices');
        Route::post('/subscription/{subscription}/cancel', [SubscriptionController::class, 'cancelSubscription'])->name('subscription.cancel');
        Route::post('/subscription/{subscription}/resume', [SubscriptionController::class, 'resumeSubscription'])->name('subscription.resume');
        
        Route::prefix('api')->name('api.')->group(function () {
            Route::get('/plans/data', [SubscriptionController::class, 'getPlansData'])->name('plans.data');
            Route::get('/plans/{plan}', [SubscriptionController::class, 'getPlan'])->name('plans.show');
            Route::get('/plans/{plan}/subscribers', [SubscriptionController::class, 'getSubscribers'])->name('plans.subscribers');
            Route::get('/company-subscriptions', [SubscriptionController::class, 'getCompanySubscriptions'])->name('company-subscriptions');
        });
    });

    // ============================================
    // COMPANY MANAGEMENT ROUTES - Admin Section
    // ============================================
    Route::prefix('admin/companies')->name('admin.companies.')->middleware('role:sysadmin|account_manager')->middleware('access:companies')->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\CompanyController::class, 'index'])->name('index');
        Route::get('/data', [App\Http\Controllers\Admin\CompanyController::class, 'getCompaniesData'])->name('data');
        Route::post('/', [App\Http\Controllers\Admin\CompanyController::class, 'store'])->name('store');
        Route::get('/{company}/properties', [App\Http\Controllers\Admin\CompanyController::class, 'getProperties'])->name('properties');
        Route::get('/{company}/tenancies', [App\Http\Controllers\Admin\CompanyController::class, 'getTenancies'])->name('tenancies');
        Route::get('/{company}/users', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanyUsers'])->name('get-users');
        Route::get('/{company}/staff', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanyStaff'])->name('staff');
        Route::get('/{company}/subscriptions', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanySubscriptions'])->name('subscriptions');
        Route::get('/{company}/subscription-invoices', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanySubscriptionInvoices'])->name('subscription-invoices');
        Route::get('/{company}/invoices', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanyInvoices'])->name('invoices');
        Route::get('/{company}/expenses', [App\Http\Controllers\Admin\CompanyController::class, 'getCompanyExpenses'])->name('expenses');
        Route::post('/{company}/users', [App\Http\Controllers\Admin\CompanyController::class, 'addUser'])->name('add-user');
        Route::delete('/{company}/users/{user}', [App\Http\Controllers\Admin\CompanyController::class, 'removeUser'])->name('remove-user');
        Route::put('/{company}/users/{user}/role', [App\Http\Controllers\Admin\CompanyController::class, 'updateUserRole'])->name('update-user-role');
        // Paid modules per company (App\Support\Modules): sysadmins only.
        Route::put('/{company}/billing-grace', [App\Http\Controllers\Admin\CompanyModuleController::class, 'grace'])->whereNumber('company')->middleware('role:sysadmin')->name('billing-grace');
        Route::put('/{company}/billing-price', [App\Http\Controllers\Admin\CompanyModuleController::class, 'price'])->whereNumber('company')->middleware('role:sysadmin')->name('billing-price');
        Route::put('/{company}/modules/{module}', [App\Http\Controllers\Admin\CompanyModuleController::class, 'update'])->whereNumber('company')->middleware('role:sysadmin')->name('modules.update');
        Route::get('/{company}', [App\Http\Controllers\Admin\CompanyController::class, 'show'])->name('show');
        Route::put('/{company}', [App\Http\Controllers\Admin\CompanyController::class, 'update'])->name('update');
        Route::delete('/{company}', [App\Http\Controllers\Admin\CompanyController::class, 'destroy'])->name('destroy');
    });

    // ============================================
    // ACCOUNT MANAGER MANAGEMENT ROUTES - Admin Section
    // ============================================
    Route::prefix('admin/account-managers')->name('admin.account-managers.')->middleware('role:sysadmin')->group(function () {
        Route::get('/', [AccountManagerController::class, 'index'])->name('index');
        Route::get('/create', [AccountManagerController::class, 'create'])->name('create');
        Route::post('/', [AccountManagerController::class, 'store'])->name('store');
        Route::get('/{id}', [AccountManagerController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [AccountManagerController::class, 'edit'])->name('edit');
        Route::put('/{id}', [AccountManagerController::class, 'update'])->name('update');
        Route::delete('/{id}', [AccountManagerController::class, 'destroy'])->name('destroy');
    });

    // ============================================
    // TENANT SPECIFIC ROUTES
    // ============================================

    // ============================================
    // M-PESA STK PUSH PAYMENT ROUTES
    // ============================================
    Route::prefix('payments/mpesa')->name('payments.mpesa.')->group(function () {
        Route::get('/status', [PaymentController::class, 'checkMpesaStatus'])->name('status');
    });

});

// ============================================
// MODULE ROUTES
// ============================================

// SMS Module Routes
require base_path('app/Modules/SMS/routes.php');

// CRM Module Routes
require base_path('app/Modules/CRM/routes.php');

// Security Module Routes
require base_path('app/Modules/Security/routes.php');

// Users Module Routes
Route::prefix('users')->group(function () {
    require base_path('app/Modules/Users/routes.php');
});

// ============================================
// API FALLBACK ROUTES (outside auth middleware)
// ============================================
Route::get('/water/api/water/readings/bulk', [WaterReadingController::class, 'getBulkReadings'])->middleware(['auth', 'access:water']);

// Accountant transaction endpoints
Route::prefix('api/wallet')->middleware(['auth'])->group(function () {
    Route::get('/pending-deposits', [App\Modules\Payments\Controllers\WalletController::class, 'apiGetPendingDeposits'])->name('api.wallet.pending-deposits');
    Route::post('/approve-deposit/{transactionId}', [App\Modules\Payments\Controllers\WalletController::class, 'apiApproveDeposit'])->name('api.wallet.approve-deposit');
    Route::post('/reject-deposit/{transactionId}', [App\Modules\Payments\Controllers\WalletController::class, 'apiRejectDeposit'])->name('api.wallet.reject-deposit');
});

// A white-label company's own website (docs/COMPANY_WEBSITE.md): contact form, and its pages on its own address.
Route::post('/site/contact', [App\Http\Controllers\SiteController::class, 'contact'])->middleware('throttle:6,1,site-contact')->name('site.contact');
// A scharge invoice through its signed public link (no sign-in), shared with whoever pays it.
Route::get('/pay/{code}', [App\Http\Controllers\InvoicePayController::class, 'short'])->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:20,1,invoice-pay-short')->name('billing.invoice.pay.short');
Route::get('/invoice/{invoice}/pay', [App\Http\Controllers\InvoicePayController::class, 'start'])->whereNumber('invoice')->middleware(['signed', 'throttle:10,1,invoice-pay'])->name('billing.invoice.pay');
Route::get('/invoice/{invoice}/pay/{ref}', [App\Http\Controllers\InvoicePayController::class, 'show'])->whereNumber('invoice')->where('ref', '[A-Za-z0-9_-]{4,80}')->middleware(['signed', 'throttle:60,1,invoice-pay-show'])->name('billing.invoice.pay.show');
Route::get('/invoice/{invoice}/pay/{ref}/status', [App\Http\Controllers\InvoicePayController::class, 'status'])->whereNumber('invoice')->where('ref', '[A-Za-z0-9_-]{4,80}')->middleware(['signed', 'throttle:30,1,invoice-pay-status'])->name('billing.invoice.pay.status');
Route::get('/invoice/{invoice}/pdf', [App\Http\Controllers\BillingController::class, 'publicPdf'])->whereNumber('invoice')->middleware(['signed', 'throttle:30,1,invoice-pdf'])->name('billing.invoice.public.pdf');
Route::get('/invoice/{invoice}', [App\Http\Controllers\BillingController::class, 'publicShow'])->whereNumber('invoice')->middleware(['signed', 'throttle:60,1,invoice-public'])->name('billing.invoice.public');
// Drop-in homes widget for a white-label company's own website: <script src="/embed/{slug}.js"></script>
Route::get('/embed/{slug}.js', [App\Http\Controllers\Api\SiteFeedController::class, 'widget'])->where('slug', '[a-z0-9-]{2,60}')->middleware('throttle:120,1,site-widget')->name('site.widget');
Route::fallback([App\Http\Controllers\SiteController::class, 'fallback']);

// Signed "Unsubscribe" link in greeting emails (App\Support\Greeting). A mail app's one-click POST has no session: the signature is the check.
Route::get('/unsubscribe/user/{user}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'show'])->whereNumber('user')->middleware(['signed', 'throttle:30,1,email-unsubscribe'])->name('email.unsubscribe');
Route::post('/unsubscribe/user/{user}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'store'])->whereNumber('user')->middleware(['signed', 'throttle:10,1,email-unsubscribe-go'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->name('email.unsubscribe.go');
// The 1x1 picture in a greeting email: records a view. Not throttled: many people's mail apps fetch it from one address.
Route::get('/email/seen/{send}.gif', \App\Http\Controllers\EmailSeenController::class)->whereNumber('send')->middleware('signed')->name('email.seen');
// Greetings calendar, wording, and who was sent and viewed each one
Route::middleware(['auth', 'role:sysadmin'])->prefix('admin/greetings')->name('admin.greetings.')->controller(\App\Http\Controllers\Admin\GreetingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/sent/{greeting}', 'sends')->where('greeting', '[a-z]+-[0-9]{4}')->name('sends');
    Route::get('/{key}/edit', 'edit')->where('key', '[a-z]+')->name('edit');
    Route::get('/{key}/preview', 'preview')->where('key', '[a-z]+')->name('preview');
    Route::put('/{key}', 'update')->where('key', '[a-z]+')->name('update');
    // Pick when it goes out (GreetingSchedule); emails:greeting-due sends it
    Route::get('/{key}/send', 'plan')->where('key', '[a-z]+')->name('plan');
    Route::post('/{key}/send', 'schedule')->where('key', '[a-z]+')->name('schedule');
    Route::delete('/{key}/send', 'cancel')->where('key', '[a-z]+')->name('cancel');
    Route::post('/{key}/sample', 'sample')->where('key', '[a-z]+')->middleware('throttle:10,1,greeting-sample')->name('sample');
});
