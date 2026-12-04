<x-mail::message>

{{ $aec_name ?? '担当幹事' }} 様

査読管理に関する注意喚起メールです。

<x-mail::panel>
状況： {{$description}}

PaperID： {{ $pid03d }}

タイトル： {{$title}}

管理ページ：[{{ $manager_url }}]({{ $manager_url }})

</x-mail::panel>

お忙しいところすみませんが、ご対応のほど、よろしくお願いいたします。


---

[{{ env('MAIL_FROM_NAME') }}]({{ env('APP_URL') }})

この注意喚起メールは担当幹事と幹事団に送信されています。

</x-mail::message>

