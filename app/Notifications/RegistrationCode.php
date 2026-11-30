<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationCode extends Notification
{
    public const VALID_FOR_MINUTES = 10;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('CampusForum 注册验证码')
            ->greeting('CampusForum 邮箱验证')
            ->line('你的注册验证码为 **'.$this->code.'**。')
            ->line('验证码在 '.self::VALID_FOR_MINUTES.' 分钟内有效。请勿将它告诉他人。');
    }
}
