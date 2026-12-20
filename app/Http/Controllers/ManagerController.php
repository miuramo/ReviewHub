<?php

namespace App\Http\Controllers;

use App\Exports\PapersExport4Hiroba;
use App\Exports\PapersExportFromView;
use App\Jobs\ExportHintFileJob;
use App\Jobs\RoRJob;
use App\Jobs\Test9w;
use App\Mail\DisableEmail;
use App\Mail\ForAuthor;
use App\Models\Bb;
use App\Models\BbMes;
use App\Models\Confirm;
use App\Models\Contact;
use App\Models\EnqueteAnswer;
use App\Models\File;
use App\Models\LogAccess;
use App\Models\LogCreate;
use App\Models\LogForbidden;
use App\Models\LogModify;
use App\Models\MailTemplate;
use App\Models\Paper;
use App\Models\RevConflict;
use App\Models\Review;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Submit;
use App\Models\User;
use App\Models\Reminder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Str;

use ZipArchive;

class ManagerController extends Controller
{

    public function rebuildPDFThumb()
    {
        if (!auth()->user()->can('role_any', 'admin|manager')) abort(403);
        File::rebuildPDFThumb();
        return redirect()->route('admin.dashboard');
    }


    /**
     * CROP Imageの確認と再作成
     */
    public function paperlist_headimg()
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        $all = Paper::whereNotNull('pdf_file_id')->get();

        return view('admin.paperlist_headimg')->with(compact("all"));
    }
    /**
     * すべての画像の再クロップを実行する
     */
    public function paperlist_headimg_recrop()
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        $all = Paper::whereNotNull('pdf_file_id')->get();
        foreach ($all as $paper) {
            $paper->pdf_file->altimg_recrop();
        }
        return redirect()->route('admin.paperlist_headimg')->with('feedback.success', 'タイトル画像の再クロップを開始しました。');
    }

    public function mailtest()
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        if (!auth()->user()->id == 1) abort(403);
        // $papers = Paper::all();
        // $mts = MailTemplate::all();
        // foreach ($mts as $mt) {
        //     foreach ($papers as $paper) {
        //         (new ForAuthor($paper, $mt))->process_send();
        //         // Mail::send(new ForAuthor($paper, $mt));
        //     }
        // }
        Reminder::allChecker();
        return redirect()->route('role.top', ['role' => 'admin'])->with('feedback.success', 'テストメールを送信しました。');
    }

    public function test9w()
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        Test9w::dispatch();
        // $this->ocr9w();
        ExportHintFileJob::dispatch();
        return redirect()->route('admin.dashboard')->with('feedback.success', 'テストQueueを実行しました。再読み込みして各種設定→LAST_QUEUEWORK_DATEが更新されていることを確認してください。');
    }

    public function ocr9w()
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        File::rebuildOcrTsv();
        // OcrJob::dispatch();
        return redirect()->route('admin.dashboard')->with('feedback.success', 'OCR Queueを実行しました。');
    }

    public function fetch_ror()
    {
        if (!auth()->user()->can('role_any', 'ec|pub|web')) abort(403);
        RoRJob::dispatch();
        return redirect()->route('role.top', ['role' => 'pub'])->with('feedback.success', 'RoRデータ収集を開始しました。1分ほどすると設定されます。');
    }


    public function paperauthorhead(Request $req)
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        $sets = Setting::where("name", "like", "SKIP_HEAD_%")->where("valid", true)->get();
        $papers = Paper::whereNotNull("pdf_file_id")->get();
        if ($req->input('action') == 'titleupdate') { // 第3要素のタイトルで書き換える
            foreach ($papers as $paper) {
                $title = $paper->title_candidate();
                foreach ($sets as $set) {
                    $title = str_replace($set->value, "", $title);
                }
                // authorheadが含まれていたら
                $pos = mb_strpos($title, mb_substr($paper->authorhead, 0, 2));
                if ($pos > -1 && $pos !== false) {
                    $title = mb_substr($title, 0, $pos);
                }
                $paper->title = $title;
                $paper->save();
            }
            return redirect()->route('admin.paperauthorhead')->with('feedback.success', 'タイトルを一括更新しました');
        }
        if ($req->input('action') == 'setfirstauthor_ifnull') { // ★★第一著者未設定★★ について、第一著者の苗字を設定する
            foreach ($papers as $paper) {
                if (mb_strlen($paper->authorhead) < 1) {
                    $myouji = explode(" ", $paper->paperowner->name)[0];
                    $paper->authorhead = $myouji;
                    $paper->save();
                }
            }
            return redirect()->route('admin.paperauthorhead')->with('feedback.success', '★★第一著者未設定★★ について、第一著者の苗字を設定しました');
        }
        if ($req->has('authorheads')) { // テキストエリアがある場合
            $lines = explode("\n", $req->input('authorheads'));
            $lines = array_map("trim", $lines);
            foreach ($lines as $n => $line) {
                $ary = explode(";;", $line);
                $ary = array_map("trim", $ary);
                $paper = Paper::find($ary[0]);
                $paper->authorhead = $ary[1];
                $paper->save();
                // info($ary);
            }
            return redirect()->route('admin.paperauthorhead')->with('feedback.success', 'updated');
        }

        return view('admin.paperauthorhead')->with(compact("papers", "sets"));
    }

    /**
     * テスト用：ワークフローを進める
     */
    public function submit_proceed(Request $req, int $subid)
    {
        if (!auth()->user()->can('role_any', 'ec|aec|meta')) abort(403);
        $submit = Submit::find($subid);
        if ($req->action == 'reset') {
            foreach ($submit->tasks as $task) {
                $task->completed = false;
                $task->completed_at = null;
                $task->require_approve = false;
                $task->object_id = null;
                $task->approved = false;
                $task->approved_at = null;
                if ($task->workflow->id > 1) {
                    $task->subject_id = null;
                }
                $task->save();
            }
            $submit->paper->status_id = 2; //投稿完了
            $submit->paper->save();
            $submit->ec_decision_at = null;
            $submit->notify_at = null;
            $submit->save();
            $submit->paper->lockAll(false);
            return redirect()->route('sub.show', ['sub' => $subid])->with('feedback.success', "すべてリセットしました。");
        } else {

            $phase = $req->phase; // 
            foreach ($submit->tasks as $task) {
                if ($task->approved) continue;
                if ($task->id > $phase) break;
                $task->random_proceed(); // いい感じに進める
            }
        }

        return redirect()->route('sub.show', ['sub' => $subid])->with('feedback.success', "自動ですすめました。");
    }

    /**
     * 受領通知（査読に進みます）を送信する
     */
    public function submit_sendreceipt(int $subid)
    {
        if (!auth()->user()->can('role_any', 'ec|aec|meta')) abort(403);
        $submit = Submit::find($subid);
        if ($submit->paper->status_id < 2) {
            return back()->with('feedback.error', "受領通知を送信しようとしましたが、まだ投稿完了していません。");
        }
        $myname = auth()->user()->name;
        $paper = $submit->paper;
        $numround = $submit->round;
        if ($numround > 1) {
            $mesround = "{$numround}回目の";
        } else {
            $mesround = "";
        }
        Bb::add_message(
            $submit,
            1, // type=1 投稿管理者と著者の掲示板
            "【" . env('MAIL_ORGANIZATION', '論文編集委員会') . "より】論文を受領いたしました",
            "{$paper->paperowner->affil}  {$paper->paperowner->name}様\n\n" . env('MAIL_ORGANIZATION', '論文編集委員会') . "の {$myname} と申します。\n\n" .
                "論文「{$submit->paper->title}」を受領いたしました。\n" .
                "{$mesround}査読に進みますので、しばらくお待ちください。\n\n"
        );
        $submit->receiptsent_at = now();
        $submit->save();
        return back()->with('feedback.success', "受領通知を送信しました。");
    }
    /**
     * 受領通知（最終原稿ありがとう）を送信する
     */
    public function submit_sendreceipt_final(int $subid)
    {
        if (!auth()->user()->can('role_any', 'ec|aec|meta')) abort(403);
        $submit = Submit::find($subid);
        if ($submit->paper->status_id < 2) {
            return back()->with('feedback.error', "受領通知を送信しようとしましたが、まだ投稿完了していません。");
        }
        $myname = auth()->user()->name;
        $paper = $submit->paper;
        // additional_message は、Confirmの、grp=7の、valid=1のものを、nameで指定して取得する
        $addmesary = Confirm::where('grp', 7)->where('valid', 1)->select('name', 'mes')->get()->pluck('mes', 'name')->toArray();
        $addmes = implode("\n\n", $addmesary);

        Bb::add_message(
            $submit,
            1, // type=1 投稿管理者と著者の掲示板
            "【" . env('MAIL_ORGANIZATION', '論文編集委員会') . "より】論文を受領いたしました",
            "{$paper->paperowner->affil}  {$paper->paperowner->name}様\n\n" . env('MAIL_ORGANIZATION', '論文編集委員会') . "の {$myname} と申します。\n\n" .
                "論文「{$submit->paper->title}」の最終原稿を受領いたしました。\n\n" . $addmes . "\n\n"
                // "なお、論文誌の発行（J-STAGE掲載）は、年に2回（6月・12月）のスケジュールを予定しております。\n\n" .
                // "出版までしばらくお時間をいただく場合がありますが、どうかご了承ください。\n\n"
        );
        return back()->with('feedback.success', "受領通知を送信しました。");
    }


    /**
     * 査読結果開示通知を送信する
     */
    public function submit_senddisclose(int $subid)
    {
        if (!auth()->user()->can('role_any', 'ec|aec|meta')) abort(403);
        $submit = Submit::find($subid);
        if ($submit->ec_decision_at == null) {
            return back()->with('feedback.error', "エラー！このボタンを押すより前に、査読結果を著者に開示してください。");
        }
        $myname = auth()->user()->name;
        $paper = $submit->paper;
        $numround = $submit->round;
        if ($numround > 1) {
            $mesround = "{$numround}回目の";
        } else {
            $mesround = "";
        }
        if ($submit->accept_id == 2) {
            $resubmit_duration_days = Setting::getary('RESUBMIT_DURATION_DAYS')[$submit->paper->category_id] ?? 30; //

            $conditional_accept_message = "再投稿期限は、本日より{$resubmit_duration_days}日後の " . date('Y年m月d日', strtotime('+' . $resubmit_duration_days . ' days')) . " です。\n";
            $conditional_accept_message .= "（再投稿期限は、著者による査読結果確認のあと、投稿一覧画面でも確認することができます。）\n\n";
            $conditional_accept_message .= "再投稿の方法は、投稿一覧 → 論文サムネイル画像をクリック → 投稿編集画面上部 に記載されますので、こちらの指示に従ってください。\n\n";
        } else {
            $conditional_accept_message = "";
        }
        Bb::add_message(
            $submit,
            1, // type=1 投稿管理者と著者の掲示板
            "【" . env('MAIL_ORGANIZATION', '論文編集委員会') . "より】第{$numround}回査読結果の開示",
            "{$paper->paperowner?->affil}  {$paper->paperowner?->name}様\n\n" . env('MAIL_ORGANIZATION', '論文編集委員会') . "の {$myname} と申します。\n\n" .
                "投稿いただいておりました論文「{$submit->paper->title}」の、\n第{$numround}回査読結果を開示いたしました。\n\n" .
                "査読結果は、投稿一覧 → 第{$numround}回査読結果（オレンジ色のボタン）から、確認してください。\n" .
                "査読結果を確認されましたら、査読結果ページ上部の「査読結果を確認した」ボタンを押してください。\n\n" .
                $conditional_accept_message .
                "ご不明な点がありましたら、掲示板にてご質問ください。\n\n"
        );
        return back()->with('feedback.success', "査読結果の開示通知を送信しました。");
    }

    /**
     * 統計情報
     */
    public function stats()
    {
        if (!auth()->user()->can('role_any', 'admin|manager')) abort(403);

        // 完了済みと現在担当中の査読を、ユーザ・種別ごとに集計する
        $past_review_stats = Review::select('user_id', 'target', DB::raw('count(*) as review_count'))
            ->where('status', 2)
            ->groupBy('user_id', 'target')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($stats) => $stats->pluck('review_count', 'target'));
        $current_review_stats = Review::select('user_id', 'target', DB::raw('count(*) as review_count'))
            ->whereIn('status', [0, 1])
            ->groupBy('user_id', 'target')
            ->get();
        $current_review_stats = $current_review_stats
            ->groupBy('user_id')
            ->map(fn ($stats) => $stats->pluck('review_count', 'target'));
        $aec_counts = DB::table('papers')
            ->join('submits', 'submits.paper_id', '=', 'papers.id')
            ->join('accepts', 'accepts.id', '=', 'submits.accept_id')
            ->select('papers.aec_id', 'accepts.judge', DB::raw('count(*) as aec_count'))
            ->whereNotNull('papers.aec_id')
            ->whereNull('papers.deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('submits as newer_submits')
                    ->whereColumn('newer_submits.paper_id', 'submits.paper_id')
                    ->where(function ($query) {
                        $query->whereColumn('newer_submits.created_at', '>', 'submits.created_at')
                            ->orWhere(function ($query) {
                                $query->whereColumn('newer_submits.created_at', '=', 'submits.created_at')
                                    ->whereColumn('newer_submits.id', '>', 'submits.id');
                            });
                    });
            })
            ->groupBy('papers.aec_id', 'accepts.judge')
            ->get();
        $current_aec_stats = $aec_counts->where('judge', 0)->pluck('aec_count', 'aec_id');
        $past_aec_stats = $aec_counts
            ->filter(fn ($stat) => $stat->judge != 0)
            ->groupBy('aec_id')
            ->map(fn ($stats) => $stats->sum('aec_count'));
        $user_ids = $past_review_stats->keys()
            ->merge($current_review_stats->keys())
            ->merge($past_aec_stats->keys())
            ->merge($current_aec_stats->keys())
            ->unique();
        $users = User::whereIn('id', $user_ids)->orderBy('name')->get()->keyBy('id');
        return view('admin.stats')->with(compact(
            'past_review_stats',
            'current_review_stats',
            'past_aec_stats',
            'current_aec_stats',
            'users'
        ));
    }

    public function user_yomi_post(Request $req)
    {
        if (!auth()->user()->can('role_any', 'admin|manager|pc')) abort(403);

        $roleid = $req->input('roleid');
        $input = $req->input('yomiinput');
        $lines = explode("\n", $input);
        $lines = array_map("trim", $lines);
        $count = 0;
        foreach ($lines as $line) {
            // $lineにふくまれる全角スペースを半角スペースに変換し、タブも半角スペースに変換する
            $line = str_replace("　", " ", $line);
            $line = str_replace("\t", " ", $line);
            // 連続する半角スペースを;;に変換する
            $line = preg_replace('/[ ]+/', ';;', $line);

            $ary = explode(";;", $line);
            $ary = array_map("trim", $ary);
            if (count($ary) >= 2) {
                $user = User::where("name", $ary[0] . " " . $ary[1])->whereIn("id", function ($query) use ($roleid) {
                    $query->select('user_id')
                        ->from('role_user')
                        ->where('role_id', $roleid);
                })->first();
                if ($user) {
                    $user->yomi = $ary[2] . " " . $ary[3];
                    $user->save();
                    $count++;
                } else {
                    $u2 = User::where("name", "like", "%" . $ary[0] . "%")->where("name", "like", "%" . $ary[1] . "%")->whereIn("id", function ($query) use ($roleid) {
                        $query->select('user_id')
                            ->from('role_user')
                            ->where('role_id', $roleid);
                    })->first();
                    if ($u2) {
                        $u2->yomi = $ary[2] . " " . $ary[3];
                        $u2->save();
                        $count++;
                    } else {
                        info("ユーザー " . $ary[0] . " " . $ary[1] . " が見つかりません。");
                    }
                }
            }
        }
        return redirect()->route('role.edit', ['role' => $req->input('rolename')])->with('feedback.success', 'ユーザーの読み仮名を ' . $count . ' 件登録しました。');
    }
}
