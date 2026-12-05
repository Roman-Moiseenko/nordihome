<?php

namespace App\Modules\Notification\Application\Actions\Mail;

use App\Modules\Mail\Mailable\Inner\FormBackMail;
use App\Modules\Shared\Application\DTOs\Lead\LeadSourceFormData;
use Illuminate\Support\Facades\Mail;

class CreateMailNotificationUseCase
{

    public function __construct(
        //MAINDO Сервис или репозитории с адресами
        // Сервис отправки
    )
    {

    }
    public function execute(LeadSourceFormData $leadData)
    {
        $mail = new FormBackMail($leadData);
        Mail::mailer('system')->to('info@nordihome.ru')->send($mail);
    }
}
