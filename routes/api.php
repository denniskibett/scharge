<?php

use App\Http\Controllers\Api\MetersController;
use App\Http\Controllers\Api\Mobile;
use App\Http\Middleware\AuthenticateMobile;
use App\Http\Middleware\MobileCan;
use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

// scharge API v1. Keys: Settings › API keys. Docs: docs/SHARET_PAYMENTS.md, docs/METERS_API.md.
Route::prefix('v1')->group(function () {
    // A white-label company's public data and viewing requests for its own website (SiteFeedController).
    Route::get('/sites/{slug}', [App\Http\Controllers\Api\SiteFeedController::class, 'show'])->where('slug', '[a-z0-9-]{2,60}')->middleware('throttle:120,1,site-feed');
    Route::post('/sites/{slug}/viewing', [App\Http\Controllers\Api\SiteFeedController::class, 'viewing'])->where('slug', '[a-z0-9-]{2,60}')->middleware('throttle:6,1,site-feed-viewing');
    // Reader app sign-in (email + password -> personal key) and smart meters (device token).
    Route::post('/auth/token', [MetersController::class, 'token'])->middleware('throttle:5,1,api-token');
    Route::post('/smart/readings', [MetersController::class, 'smart'])->middleware('throttle:240,1,api-smart');
    // Integrations › Smart meters & IoT: a vendor cloud posts readings for all a company's meters by serial (gateway key).
    Route::post('/meter-readings', [App\Http\Controllers\Api\MeterGatewayController::class, 'store'])->middleware('throttle:240,1,api-meter-gateway');

    Route::middleware(['throttle:120,1,api', 'api.key'])->group(function () {
        Route::get('/me', [V1Controller::class, 'me']);
        Route::delete('/auth/token', [MetersController::class, 'revoke']);

        Route::get('/invoices/{id}', [V1Controller::class, 'invoice'])->whereNumber('id');
        Route::post('/invoices/{id}/pay-link', [V1Controller::class, 'payLink'])->whereNumber('id')->middleware('api.key:collect');

        // Read API for white-label clients (docs/WHITE_LABEL.md): all of the key's company's records, page by page.
        Route::get('/{collection}', [V1Controller::class, 'collection'])->whereIn('collection', V1Controller::COLLECTIONS);

        Route::get('/meters', [MetersController::class, 'index']);
        Route::get('/meters/{id}', [MetersController::class, 'show'])->whereNumber('id');
        Route::get('/meters/{id}/readings', [MetersController::class, 'readingsIndex'])->whereNumber('id');
        Route::middleware('api.key:meters')->group(function () {
            Route::post('/meters', [MetersController::class, 'store']);
            Route::post('/meters/{id}/readings', [MetersController::class, 'record'])->whereNumber('id');
            Route::post('/meters/{id}/device-token', [MetersController::class, 'deviceToken'])->whereNumber('id');
            Route::post('/readings/batch', [MetersController::class, 'batch']);
        });
    });
});

// scharge app (Android; docs/MOBILE_APP.md). One app for every role: the server lists each person's
// screens (MobileAccess::screens) and checks every call again. Sign in: SMS code once per phone, then phone lock / PIN.
Route::prefix('v1/app')->group(function () {
    Route::post('/auth/code', [Mobile\AuthController::class, 'sendCode'])->middleware('throttle:6,1,app-code');
    Route::post('/auth/verify', [Mobile\AuthController::class, 'verifyCode'])->middleware('throttle:10,1,app-verify');
    Route::post('/auth/password', [Mobile\AuthController::class, 'password'])->middleware('throttle:5,1,app-password');
    Route::post('/auth/register', [Mobile\AuthController::class, 'register'])->middleware('throttle:10,1,app-register');

    Route::post('/errors', [Mobile\DeviceController::class, 'error'])->middleware('throttle:30,1,app-errors'); // crash reports, signed in or not

    Route::middleware(['throttle:180,1,app', AuthenticateMobile::class])->group(function () {
        Route::get('/me', [Mobile\AuthController::class, 'me']);
        Route::post('/device', [Mobile\DeviceController::class, 'update']); // push address and versions (docs/APP_DATA.md)
        Route::get('/notifications', [Mobile\AuthController::class, 'notifications']);
        Route::post('/auth/pin', [Mobile\AuthController::class, 'setPin']);
        Route::post('/auth/unlock', [Mobile\AuthController::class, 'unlock'])->middleware('throttle:10,1,app-unlock');
        Route::post('/auth/logout', [Mobile\AuthController::class, 'logout']);

        // Tenants: their own records only.
        Route::prefix('tenant')->group(function () {
            Route::get('/summary', [Mobile\TenantController::class, 'summary'])->middleware(MobileCan::class.':tenant,invoices.view');
            Route::get('/bills', [Mobile\TenantController::class, 'bills'])->middleware(MobileCan::class.':tenant,invoices.view');
            Route::get('/bills/{id}', [Mobile\TenantController::class, 'bill'])->whereNumber('id')->middleware(MobileCan::class.':tenant,invoices.view');
            Route::get('/bills/{id}/pay', [Mobile\TenantController::class, 'payOptions'])->whereNumber('id')->middleware(MobileCan::class.':tenant,invoices.view');
            Route::post('/bills/{id}/pay-credit', [Mobile\TenantController::class, 'payFromCredit'])->whereNumber('id')->middleware([MobileCan::class.':tenant,invoices.view', 'throttle:10,1,app-credit']);
            Route::post('/bills/{id}/sharet', [Mobile\TenantController::class, 'sharet'])->whereNumber('id')->middleware([MobileCan::class.':tenant,invoices.view', 'throttle:10,1,app-sharet']);
            Route::get('/wallet', [Mobile\TenantController::class, 'wallet'])->middleware(MobileCan::class.':tenant,payments.view');
            Route::get('/water', [Mobile\TenantController::class, 'water'])->middleware(MobileCan::class.':tenant,tenants.view');
            Route::post('/water/query', [Mobile\TenantController::class, 'waterQuery'])->middleware([MobileCan::class.':tenant,maintenance.manage', 'throttle:5,60,app-water']);
            Route::get('/payments', [Mobile\TenantController::class, 'payments'])->middleware(MobileCan::class.':tenant,payments.view');
            Route::get('/repairs', [Mobile\TenantController::class, 'repairs'])->middleware(MobileCan::class.':tenant,maintenance.view');
            Route::post('/repairs', [Mobile\TenantController::class, 'reportRepair'])->middleware(MobileCan::class.':tenant,maintenance.manage');
            Route::post('/suggestions', [Mobile\TenantController::class, 'suggest'])->middleware([MobileCan::class.':tenant,tenants.view', 'throttle:5,60,app-suggest']);
        });

        // Owners, landlord staff, field staff, BnB hosts, scharge staff: company-scoped.
        Route::get('/rent', [Mobile\StaffController::class, 'rent'])->middleware(MobileCan::class.':staff,payments.view');
        Route::get('/bills', [Mobile\StaffController::class, 'bills'])->middleware(MobileCan::class.':staff,invoices.view');
        Route::get('/bills/{id}', [Mobile\StaffController::class, 'bill'])->whereNumber('id')->middleware(MobileCan::class.':staff,invoices.view');
        Route::get('/payments', [Mobile\StaffController::class, 'payments'])->middleware(MobileCan::class.':staff,payments.view');
        Route::get('/paybill/unmatched', [Mobile\StaffController::class, 'unmatched'])->middleware(MobileCan::class.':staff,payments.view');
        Route::post('/paybill/{id}/assign', [Mobile\StaffController::class, 'assign'])->whereNumber('id')->middleware(MobileCan::class.':staff,payments.manage');
        Route::get('/tenants', [Mobile\StaffController::class, 'tenants'])->middleware(MobileCan::class.':staff,tenants.view');
        Route::get('/units', [Mobile\StaffController::class, 'units'])->middleware(MobileCan::class.':staff,properties.view');
        Route::get('/bookings', [Mobile\StaffController::class, 'bookings'])->middleware(MobileCan::class.':staff,properties.view');
        Route::get('/suggestions', [Mobile\StaffController::class, 'suggestions'])->middleware(MobileCan::class.':staff,tenants.manage');
        // Admin › Companies: sysadmins, and account managers on the companies they own (CompanyAccess, owner_id).
        Route::get('/board/bd', [Mobile\BoardController::class, 'bd']);     // sysadmin: Business Dev
        Route::get('/board/ops', [Mobile\BoardController::class, 'ops']);   // sysadmin: OPS
        Route::get('/companies', [Mobile\StaffController::class, 'companies'])->middleware(MobileCan::class.':companies,companies.view');
        Route::get('/meters', [Mobile\FieldController::class, 'meters'])->middleware(MobileCan::class.':staff,water.view');
        Route::get('/meters/{id}/readings', [Mobile\FieldController::class, 'readings'])->whereNumber('id')->middleware(MobileCan::class.':staff,water.view');
        Route::post('/meters/{id}/readings', [Mobile\FieldController::class, 'record'])->whereNumber('id')->middleware(MobileCan::class.':staff,water.manage');
        Route::get('/repairs', [Mobile\FieldController::class, 'repairs'])->middleware(MobileCan::class.':staff,maintenance.view');
        Route::post('/repairs/{id}', [Mobile\FieldController::class, 'updateRepair'])->whereNumber('id')->middleware(MobileCan::class.':staff,maintenance.manage');
        Route::post('/repairs/{id}/visit', [Mobile\FieldController::class, 'visit'])->whereNumber('id')->middleware(MobileCan::class.':staff,maintenance.manage');

        // CRM for scharge's sales people (sysadmin, account_manager, sales): their own book through CrmAccess.
        Route::prefix('crm')->group(function () {
            $view = MobileCan::class.':crm,crm.view';
            $manage = MobileCan::class.':crm,crm.manage';
            Route::get('/summary', [Mobile\CrmController::class, 'summary'])->middleware($view);
            Route::get('/prospects', [Mobile\CrmController::class, 'prospects'])->middleware($view);
            Route::get('/prospects/{id}', [Mobile\CrmController::class, 'prospect'])->whereNumber('id')->middleware($view);
            Route::post('/prospects/{id}/stage', [Mobile\CrmController::class, 'stage'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/follow-ups', [Mobile\CrmController::class, 'addFollowUp'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/reply/handled', [Mobile\CrmController::class, 'replyHandled'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/reply', [Mobile\CrmController::class, 'replyAnswer'])->whereNumber('id')->middleware([$manage, 'throttle:20,1,app-crm-reply']);
            Route::get('/prospects/{id}/playbook', [Mobile\CrmController::class, 'playbook'])->whereNumber('id')->middleware($view);
            Route::match(['put', 'post'], '/prospects/{id}/playbook/draft', [Mobile\CrmController::class, 'savePlaybookDraft'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/playbook/send', [Mobile\CrmController::class, 'sendPlaybook'])->whereNumber('id')->middleware([$manage, 'throttle:20,1,app-crm-send']);
            Route::post('/prospects/{id}/playbook/compose', [Mobile\CrmController::class, 'composePlaybook'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/playbook/form', [Mobile\CrmController::class, 'formShared'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects', [Mobile\CrmController::class, 'createProspect'])->middleware($manage);
            Route::post('/prospects/{id}', [Mobile\CrmController::class, 'updateProspect'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/contacts', [Mobile\CrmController::class, 'addContact'])->whereNumber('id')->middleware($manage);
            Route::post('/prospects/{id}/feedback', [Mobile\CrmController::class, 'requestFeedback'])->whereNumber('id')->middleware($manage);
            Route::post('/follow-ups/{id}/draft', [Mobile\CrmController::class, 'sendDraft'])->whereNumber('id')->middleware([$manage, 'throttle:20,1,app-crm-send']);
            Route::get('/follow-ups', [Mobile\CrmController::class, 'followUps'])->middleware($view);
            Route::post('/follow-ups/{id}', [Mobile\CrmController::class, 'updateFollowUp'])->whereNumber('id')->middleware($manage);
            Route::get('/requests', [Mobile\CrmController::class, 'requests'])->middleware($view);
            Route::get('/waitlist', [Mobile\CrmController::class, 'waitlist'])->middleware($view);
            Route::post('/waitlist/{id}', [Mobile\CrmController::class, 'updateWaitlist'])->whereNumber('id')->middleware($manage);
            Route::get('/sales', [Mobile\CrmController::class, 'sales'])->middleware($view);
        });

        // Gate & visitors: guards, managers, BnB hosts and tenants, each on their own units (Gate service).
        Route::get('/gate/passes', [Mobile\FieldController::class, 'passes']);
        Route::post('/gate/verify', [Mobile\FieldController::class, 'verify']);
        Route::post('/gate/passes', [Mobile\FieldController::class, 'issue']);
        Route::post('/gate/passes/{id}', [Mobile\FieldController::class, 'act'])->whereNumber('id');
    });
});

