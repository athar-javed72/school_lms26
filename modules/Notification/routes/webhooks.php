<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\Http\Controllers\Webhooks\SmsDeliveryReportController;

Route::post('sms-dlr/{organization_uuid}', SmsDeliveryReportController::class)->name('sms_dlr');
