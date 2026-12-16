<?php

namespace Modules\Sms\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Sms\Entities\SmsMessage;
use Modules\Sms\Services\SmsManager;

class SendSmsMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $smsMessageId;

    public function __construct(int $smsMessageId)
    {
        $this->smsMessageId = $smsMessageId;
    }

    public function handle(SmsManager $smsManager): void
    {
        $sms = SmsMessage::query()->find($this->smsMessageId);

        if (! $sms || $sms->status !== SmsMessage::STATUS_PENDING) {
            return;
        }

        $smsManager->deliverMessage($sms);
    }
}
