<?php

namespace App\Mail;

use App\Models\Paper;
use App\Models\Setting;
use Illuminate\Mail\Mailables\Content;

class Reminder4Manager extends RetryMailable
{
    public int $paper_id;

    public array $warnings;

    /**
     * Create a new message instance.
     */
    public function __construct(int $_paper_id, array $_warnings)
    {
        $this->paper_id = $_paper_id;
        $this->warnings = $_warnings;

        $paper = Paper::find($this->paper_id);
        if ($paper->aec_id) {
            $this->mail_to_cc['to'] = $paper->aec->email ?? $paper->get_mail_manager();
            $this->mail_to_cc['cc'] = $paper->get_mail_manager();
        } else {
            $this->mail_to_cc['to'] = $paper->get_mail_manager();
            $this->mail_to_cc['cc'] = [];
        }
        $aec_name = $paper->aec->name ?? '幹事団の皆';

        // $organization = env('MAIL_ORGANIZATION', '論文編集委員会'); // 環境変数から組織名を取得
        $abb = strtoupper(Setting::getValue('CONFTITLE_ABB'));
        $name = $paper->title ?? '';
        $this->subject = '〈'.$abb.'-'.$paper->id_03d().'〉'.'注意【'.$aec_name.'様へ：'.implode(', ', $this->warnings).'】';
        

        $this->content = new Content(
            markdown: 'emails.reminder4manager',
            with: [
                'aec_name' => $aec_name,
                'pid03d' => $paper->id_03d(),
                'description' => implode(', ', $this->warnings),
                'title' => $paper->title ?? '',
                'manager_url' => route('paper.manage', ['paper' => $paper->id]),
            ],
        );
    }
}
