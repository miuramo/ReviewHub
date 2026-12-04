<?php

namespace App\Models;

use App\Mail\Reminder4Manager;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Reminder extends Model
{
    use HasFactory;

    public $timestamps = false;

    public static function debug($reminder_id)
    {
        Log::debug('Reminder::debug called at '.date('H:i:s').' '.gethostname()." (id: {$reminder_id})");
        //
    }
    //
    public static function allChecker($reminder_id = 0)
    {
        if ($reminder_id === 0) {
            $reminder_id = self::first()->id;
        }
        self::submitChecker($reminder_id);
        self::paperChecker($reminder_id);
    }

    public static function submitChecker($reminder_id)
    {
        $warnings_submits = Submit::all()->map(function ($submit) {
            return [
                'paper_id' => $submit->paper_id,
                'warnings' => $submit->warningsForReminder(),
            ];
        })->filter(function ($item) {
            return ! empty($item['warnings']);
        });

        $reminder = self::find($reminder_id);
        foreach ($warnings_submits as $item) {
            $reminder->sendReminderEmails($item);
        }
    }

    public static function paperChecker($reminder_id)
    {
        $warning_aecmetaassign = Paper::all()->map(function ($paper) {
            return [
                'paper_id' => $paper->id,
                'warnings' => $paper->warningsForReminder(),
            ];
        })->filter(function ($item) {
            return ! empty($item['warnings']);
        });

        $reminder = self::find($reminder_id);
        foreach ($warning_aecmetaassign as $item) {
            $reminder->sendReminderEmails($item);
        }
    }

    public function sendReminderEmails($item): void
    {
        // メール通知
        (new Reminder4Manager($item['paper_id'], $item['warnings']))->process_send();
    }
}
