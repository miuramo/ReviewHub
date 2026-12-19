<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Review extends MetaModel
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'submit_id',
        'paper_id',
        'user_id',
        'category_id',
        'target',
        'status',
    ];

    public function paper()
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }
    public function scores()
    {
        return $this->hasMany(Score::class);
    }
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function submit()
    {
        return $this->belongsTo(Submit::class, 'submit_id');
    }

    public function save_user_id(?int $user_id): void
    {
        $this->user_id = $user_id;
        $this->save();
    }

    public function task()
    {
        return $this->hasOne(Task::class, 'submit_id', 'submit_id')
            ->where('subject_id', $this->user_id)
            ->where('workflow_id', 4);
    }
    public function reviewTasks()
    {
        return Task::where('submit_id', $this->submit_id)
            ->where('subject_id', $this->user_id)
            ->where('workflow_id', 4);
    }
    public function hasInProgressTask(): bool
    {
        return $this->reviewTasks()->where('started', 1)->where('completed', 0)->exists();
    }
    /**
     * 査読の種類を返す
     */
    public function review_type_name(): string
    {
        $ary = [
            0 => '査読',
            1 => 'メタ査読',
            2 => '最終判定',
        ];
        return $ary[$this->target] ?? "査読";
    }

    /**
     * この査読のトークンを生成（査読者同士の参照用）
     */
    public function token()
    {
        return sha1($this->id . $this->user_id . $this->paper_id . $this->category_id);
    }
    /**
     * 査読依頼→回答時のトークン
     */
    public function token_for_request()
    {
        return sha1($this->id . $this->user_id . $this->paper_id . $this->category_id . "request" . $this->status);
    }

    /**
     * メールから承諾リンクを押してくれた
     */
    public function do_accept(): bool
    {
        // もし、すでに査読者2名開始している場合は、ペンディングにする（メールを送らない）
        $count = Review::where('paper_id', $this->paper_id)
            ->where('submit_id', $this->submit_id)
            ->where('target', $this->target)
            ->where('status', '>', 0) // 開始前ではない。
            ->count();
        if ($count >= 2) {
            return false; // すでに2名以上の査読者がいるので、何もしない
        }
        $this->status = 1; // 承諾状態にする
        $this->save();
        return true;
    }


    /**
     * 査読開始（内諾が得られた！＆まだ人数が2名未満）→ タスクを作る（念の為査読者確認フェーズにはいる）
     */
    public function do_assign(): bool
    {
        abort_unless($this->isForCurrentSubmit(), 409, '過去ラウンドの査読依頼は受け付けられません。');
        $submit = $this->submit;
        $revuid = $this->user_id;
        // タスクがないか確認
        $task = Task::where('submit_id', $submit->id)
            ->where('subject_id', $revuid)
            ->where('workflow_id', 4)
            ->first();
        if ($task) {
            if (!$task->completed && !$task->started) {
                $task->started = true;
                $task->save();
            }
            return false;
        }
        $task = Task::createReviewTask($submit, $revuid);
        $review_duration_days = Setting::getary("REVIEW_DURATION_DAYS");
        $review_duration_days = $review_duration_days ?? [24, 10, 5]; // デフォルトは24日
        //TODO: ここを設定で指定する。[24, 10, 5] のように、通常、メタ、最終判定の順で日数を指定する。
        $task->due_date = $task->addDaysToDate($review_duration_days[$this->target]);
        $task->started = true; // タスクを開始状態にする
        $task->save();

        $conftitle = Setting::getval('CONFTITLE');
        if ($this->target == 2) {
            Bb::add_message(
                $submit,
                2,
                "【{$conftitle}】最終判定のお願い",
                "{$this->user->affil}  {$this->user->name}様\n\nお忙しいところすみませんが、査読結果が揃いましたので、確認および最終判定をお願いいたします。\n\n以下のURLから、確認してください。\n" . env('APP_URL') . "/role/rev/top",
                $this->id,
            );
        } else {
        }
        return true;
    }

    public function isForCurrentSubmit(): bool
    {
        return $this->submit_id !== null
            && $this->paper?->currentsubmit()->value('id') == $this->submit_id;
    }

    public function message_accept_by_maillink(): string
    {
        $message = "査読をお引き受けいただき、ありがとうございます。<br>" .
            "早速ではありますが、査読を開始させていただきます。<br>" .
            "査読の案内をメールでお送りしますので、ご確認ください。<br>" .
            "（届かない場合は迷惑メールフォルダもご確認ください。）<br><br>" .
            "◆ ログイン方法について（※初回／不明な場合のみ）：<br>" .
            "以下の手順にしたがって、査読システムのパスワードを設定してください。<br>" .
            "(1) [:URL_FORGETPASS:] にて、<b>[:EMAIL:]</b> を入力してください。<br>" .
            "しばらくすると、パスワード再設定メールがとどきます。<br>" .
            "(2) パスワード再設定メールに書かれたURLから、パスワードを設定してください。<br>" .
            "<br>" .
            "◆ PDFのダウンロードと、査読の方法について：<br>" .
            "査読システム [:APP_URL:] をブラウザで開いてください。<br>" .
            "ログイン後、画面上部の「査読」をおしてください。その後、「査読を開始する」をおしてください。<br>" .
            "<br>" .
            "引き続き、どうぞよろしくお願いいたします。";
        $message = str_replace(
            ["[:URL_FORGETPASS:]", "[:EMAIL:]", "[:APP_URL:]"],
            [
                "<a class=\"underline hover:bg-lime-200 text-blue-500\" target=\"_blank\" href=\"" . route("password.request") . "\">" . route("password.request") . "</a>",
                $this->user->email,
                "<a class=\"underline hover:bg-lime-200 text-blue-500\" target=\"_blank\" href=\"" . config('app.url') . "\">" . config('app.url') . "</a>"
            ],
            $message
        );
        return $message;
    }


    /**
     * 査読割り当て
     * status 3が最終判定 2がメタ 1が通常 0以下が解除
     */
    public static function review_assign(int $submit_id, int $user_id, int $ismeta2): bool
    {
        // すでに、user_idがsubmit_idに割り当てられている場合は、エラーとしてfalseを返す
        $existing = Review::where('user_id', $user_id)->where('submit_id', $submit_id)->first();
        if ($existing && $ismeta2 > 0) {
            return false;
        }
        $ismeta2 = intval($ismeta2);
        $submit = Submit::find($submit_id);
        if ($ismeta2 > 0) {
            DB::transaction(function () use ($submit, $user_id, $ismeta2) {
                // 既存のデータがあれば、それを読み取って修正する
                $rev = Review::where('user_id', $user_id)->where('submit_id', $submit->id)->first();
                if ($rev != null) {
                    $rev->submit_id = $submit->id;
                    $rev->category_id = $submit->category_id;
                    $rev->target = $ismeta2 - 1;
                    $rev->save();
                } else {
                    Review::firstOrCreate([
                        'submit_id' => $submit->id,
                        'paper_id' => $submit->paper->id,
                        'user_id' => $user_id,
                        'category_id' => $submit->category_id,
                        'target' => $ismeta2 - 1,
                        'status' => 0, // 開始前
                    ]);
                }
            });
            // Paperをロックする（最初に1回やればよいが、査読者割り当て時に行う。）
            $paper = Paper::find($submit->paper_id);
            $paper->lockAll(true);
        } else {
            $dat = Review::where([['user_id', $user_id], ['submit_id', $submit_id]])->get();
            foreach ($dat as $r) {
                $r->delete();
            }
        }
        return true;
    }

    /**
     * 数をしらべる。( field = paper_id or user_id )
     */
    public static function revass_stat(int $catid, string $field = "user_id"): array
    {
        $tmp = Review::select(DB::raw("count(id) as count, {$field}, target"))
            ->where('category_id', $catid)
            ->groupBy($field)
            ->groupBy("target")
            ->orderBy($field)
            ->get();
        $ret = [];
        foreach ($tmp as $n => $t) {
            $ret[$t->{$field}][$t->target] = $t->count;
        }
        return $ret;
    }
    public static function revass_stat_allcategory(): array
    {
        $field = "user_id";
        $tmp = Review::select(DB::raw("count(id) as count, {$field}, target"))
            ->groupBy($field)
            ->groupBy("target")
            ->orderBy($field)
            ->get();
        $ret = [];
        foreach ($tmp as $n => $t) {
            $ret[$t->{$field}][$t->target] = $t->count;
        }
        return $ret;
    }

    /**
     * ネストした配列で返す
     * arr[paper_id][user_id] = rev
     */
    public static function arr_pu_rev(): array
    {
        $ret = [];
        foreach (Review::all() as $a) {
            $ret[$a->paper_id][$a->user_id] = $a;
        }
        return $ret;
    }
    /**
     * ネストした配列で返す
     * arr[paper_id][user_id] = status(2:meta 1:normal)
     */
    public static function arr_pu_status(): array
    {
        $ret = [];
        foreach (Review::all() as $a) {
            $ret[$a->paper_id][$a->user_id] = $a->target + 1;
        }
        return $ret;
    }
    /**
     * ネストした配列で返す
     * arr[paper_id][user_id] = star span
     */
    public static function arr_pu_star(iterable $papers): array
    {
        $ret = [];
        $colors = ["teal", "cyan", "red"];
        $submitIds = collect($papers)->pluck('currentsubmit.id')->filter();
        foreach (Review::whereIn('submit_id', $submitIds)->get() as $a) {
            $status = $a->target + 1;
            $span = "<span class=\"text-2xl text-{$colors[$status]}-500\">★</span>";
            $ret[$a->paper_id][$a->user_id] = $span;
        }
        return $ret;
    }

    /**
     * 査読者名を取得する
     * ret[paper_id][target][user_id] = name
     */
    public static function arr_pu_revname(): array
    {
        $ret = [];
        foreach (Review::all() as $a) {
            $ret[$a->paper_id][$a->target][$a->user_id] = $a->user->name;
        }
        return $ret;
    }

    /**
     * 査読割り当ての前に、全査読者の利害を抽出する
     */
    public static function extractAllCoAuthorRigais(): void
    {
        // 査読者とメタ査読者
        $roles = Role::where("name", "like", "%rev")->get();
        foreach ($roles as $role) {
            foreach ($role->users as $revu) {
                // 自著分、共著分については、さきにRevConflictを作成しておく
                $author_papers = Paper::where("owner", $revu->id)->get();
                foreach ($author_papers as $p) {
                    $revcon = RevConflict::firstOrCreate([
                        'user_id' => $revu->id,
                        'paper_id' => $p->id,
                        'bidding_id' => 1, // 1が共著者利害
                    ]);
                }
                $user = User::find($revu->id);
                foreach ($user->coauthor_papers() as $p) {
                    $revcon = RevConflict::firstOrCreate([
                        'user_id' => $revu->id,
                        'paper_id' => $p->id,
                        'bidding_id' => 1, // 1が共著者利害
                    ]);
                }
            }
        }
    }

    // status 0は未回答、1は回答中、2は完了 を更新する
    public function validateOneRev(): void
    {
        $finish_vpids_ary = Score::where('review_id', $this->id)->whereNotNull('valuestr')->whereHas('viewpoint', function ($query) {
            $query->where('mandatory', 1)->whereRaw("target & ? != 0", [pow(2, $this->target)]);
        })->get()->pluck('viewpoint_id')->toArray();
        $finish_vpids = count($finish_vpids_ary);
        $all_vpids = Viewpoint::where('category_id', $this->category_id)->where('mandatory', 1)->whereRaw("target & ? != 0", [pow(2, $this->target)])->pluck('id')->toArray();
        if ($finish_vpids == 0) {
            return; // まだ未回答のまま
        } else if ($finish_vpids == count($all_vpids)) {
            // 厳密には、全ての必須項目が埋まっているかどうかをチェックするべき
            sort($finish_vpids_ary);
            sort($all_vpids);
            $answered = serialize($finish_vpids_ary);
            $expected = serialize($all_vpids);
            if ($answered == $expected) {
                $this->status = 2;
            } else {
                $this->status = 1;
            }
        } else {
            $this->status = 1;
        }
        $this->save();
    }

    /**
     * 未回答があると $rev->scores は抜けてしまうので、viewpoints をつかってKey->value として確実に配列で返す。
     * @param $only_score が 1のとき、number が含まれるものだけに限定する（通常はしないので0）
     * @param $accepted が 0のとき、doReturnAcceptOnly が 1のものは表示しない
     */
    public function scores_and_comments(int $only_doreturn = 1, int $only_score = 0, int $accepted = 1): array
    {
        $aryscores = $this->scores->pluck("valuestr", "viewpoint_id")->toArray();
        // $vps = Viewpoint::where('category_id', $this->category_id)->orderBy('orderint')->get();
        $vps = Viewpoint::by_category_target($this->category_id, $this->target); //ここは単一の査読(Review)にもとづいているので、Review.targetのみでよい。（複数targetをループでまわす必要はない）
        $ret = [];
        foreach ($vps as $vp) {
            if ($only_doreturn && !$vp->doReturn) continue;
            if ($only_score && strpos($vp->content, "number") === false) continue;
            // Primaryじゃないとき(target=0)、forrev=0のときは表示しない
            // if ($this->target != $vp->target) continue; ここは関係ない。
            if (!$accepted && $vp->doReturnAcceptOnly) continue;

            $ret[$vp->desc] = (isset($aryscores[$vp->id])) ? $aryscores[$vp->id] : "(未入力)";
        }
        return $ret;
    }
    // 判定
    public function judge(): string
    {
        $ret = $this->scores_and_comments(1, 0, 0);
        $ret = str_replace(["(", ")"], "", $ret); // (未入力) の括弧を消す
        return $ret['判定結果'] ?? $ret['措置'] ?? $ret['査読結果'] ?? '??';
    }

    public function lockme(bool $lock = true): void
    {
        $this->locked = $lock;
        $this->save();
    }

    /**
     * txtに含まれるURLをリンクに変換する
     */
    public static function urllink(string $txt): string
    {
        $txt = preg_replace_callback('!(<a [^>]+?>.+?</a>)|(https?://[a-zA-Z0-9_./~%:#?=&;\-\p{L}\p{N}]+)!iu', ["App\Models\Review", "urllink_callback"], $txt);
        $txt = strip_tags($txt, "<a>");
        return $txt;
    }

    public static function urllink_callback(mixed $match): ?string
    {
        if ($match[1]) {
            // 最初から<a>タグで囲まれている場合
            if (preg_match('/<a .*?href *?= *\"(http[^\"]+?)\"[^>]*?>(.+?)<\/a>/i', $match[1], $matches)) {
                //  <a>タグの href属性が http から始まっている場合（javascript対策）
                return sprintf(
                    '<a class="text-blue-600 hover:underline" href="%1$s" target="_blank">%2$s</a>',
                    htmlspecialchars($matches[1]),
                    htmlspecialchars($matches[2]),
                );
            } else {
                //  <a>タグの href属性が http から始まっていない場合はエスケープして出力
                return htmlspecialchars($match[1]);
            }
        } elseif ($match[2]) {
            // <a>タグで囲まれていないけど http://～ から始まっている場合
            $url = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return sprintf(
                '<a class="text-blue-600 hover:underline" href="%1$s" target="_blank">%1$s</a>',
                htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
            );
        }
        return null;
    }

    /**
     * すべてのstatusを更新する（査読未完了のチェックの前に実行する）
     */
    public static function validateAllRev(): void
    {
        $all = Review::all();
        foreach ($all as $rev) {
            $rev->validateOneRev();
        }
    }

    /**
     * 自分が入力したスコア一覧 (indexcatの下に表示するmyscoresで使用)
     * @param int $uid
     * @param int $cat_id
     * 
     * @return array
     * $ret['titles'] = $titles;
     * $ret['scores'] = $scores;
     * $ret['descs'] = $descs;
     */
    public static function my_scores(int $uid, int $cat_id): array
    {
        // review list
        $sql1 =
            'select reviews.id, paper_id, title from reviews left join papers on reviews.paper_id = papers.id where reviews.user_id = ' .
            $uid .
            " and reviews.category_id = $cat_id order by paper_id";
        $res1 = DB::select($sql1);
        $titles = [];
        foreach ($res1 as $res) {
            $titles[$res->paper_id] = $res->title;
        }
        $sql2 =
            'select paper_id, viewpoint_id, value, orderint, `desc` from scores ' .
            ' left join reviews on scores.review_id = reviews.id' .
            ' left join viewpoints on scores.viewpoint_id = viewpoints.id' .
            ' where reviews.user_id = ' .
            auth()->id() .
            " and reviews.category_id = $cat_id " .
            ' and value is not null order by paper_id, orderint';
        $res2 = DB::select($sql2);
        $scores = [];
        $descs = [];
        foreach ($res2 as $res) {
            $scores[$res->paper_id][$res->viewpoint_id] = $res->value;
            $descs[$res->viewpoint_id] = $res->desc;
        }
        $ret['titles'] = $titles;
        $ret['scores'] = $scores;
        $ret['descs'] = $descs;
        return $ret;
    }

    /**
     * あるPaperIDに対して、査読者のスコアを取得する
     * @param int $paper_id
     * @param int $cat_id
     * 
     */
    public static function get_scores(int $paper_id, int $cat_id): array
    {
        $sql1 =
            'select reviews.id, paper_id, title, name, affil, target, status from reviews ' .
            'left join papers on reviews.paper_id = papers.id ' .
            'left join users on reviews.user_id = users.id ' .
            'where reviews.paper_id = ' . $paper_id .
            " and reviews.category_id = $cat_id order by target desc, id";
        $res1 = DB::select($sql1);
        $names = [];
        $target = [];
        foreach ($res1 as $res) {
            $names[$res->id] = $res->name . " (" . $res->affil . ")";
            $target[$res->id] = $res->target;
        }
        $sql2 =
            'select scores.review_id, viewpoint_id, value, orderint, viewpoints.target, viewpoints.`desc` from scores ' .
            ' left join reviews on scores.review_id = reviews.id' .
            ' left join viewpoints on scores.viewpoint_id = viewpoints.id' .
            " where review_id in (select id from reviews where paper_id = {$paper_id}) " .
            " and reviews.category_id = $cat_id " .
            ' and value is not null order by orderint'; // ここのforrev desc で、先にforrevを表示する。
        $res2 = DB::select($sql2);
        $scores = [];
        $descs = [];
        foreach ($res2 as $res) {
            $scores[$res->review_id][$res->viewpoint_id] = $res->value;
            $descs[$res->viewpoint_id] = $res->desc;
        }
        $ret['names'] = $names;
        $ret['target'] = $target;
        $ret['scores'] = $scores;
        $ret['descs'] = $descs;
        return $ret;
    }

    public function heads(): array
    {
        // $fs = ['target','status','request_at','start_at','end_at','created_at','updated_at'];
        $fs = ['target', 'status', 'request_at', 'start_at', 'end_at'];
        // $fs に該当する、schema comment を取得
        $heads = [];
        $comments = $this->get_table_comments();
        foreach ($fs as $f) {
            $heads[$f] = $comments[$f] ?? $f;
        }
        return $heads;
    }
    public function deleteTask(): void
    {
        foreach ($this->reviewTasks()->get() as $task) {
            $task->delete();
        }
    }

    public static function lock_disclosed_reviews(): void
    {
        $disclosed_reviews = Review::where('status', 2)->get(); // status 2は完了済みの査読
        foreach ($disclosed_reviews as $review) {
            if ($review->submit->ec_decision_at) {
                $review->locked = true;
                $review->save();
            }
        }
    }

    public function updateReviewDownloadedAt(): ?string
    {
        $pdf = $this->paper?->pdf_file;
        $round = $this->submit?->round;
        if (!$pdf || $round === null || ($pdf->round ?? $pdf->guessReviewRound()) != $round) return null;

        if ($this->downloaded_at && (!$this->request_at || $this->downloaded_at >= $this->request_at)) {
            return substr($this->downloaded_at, 0, 16);
        }
        // 最初は、現在のPaper->pdf_file_id をみる。
        $this->downloaded_at = LogAccess::date_user_access_file($this->user_id, $pdf->id, $this->request_at);
        // もし、null だったら、submit(round)の投稿受理receiptsent_at から過去のファイルを遡って検索し、最初にみつかったPDFファイルのアクセス日時を取得する。
        if (!$this->downloaded_at) {
            $receiptsent_at = $this->submit->receiptsent_at ?? $this->submit->submitted_at ?? null;
            if ($receiptsent_at) {
                // $receiptsent_at から過去に遡って、著者がアップロードしたファイルを検索し、最初のものに着目する。
                $files = $this->paper->files()->where('created_at', '<', $receiptsent_at)->where('filetype_id', 1)
                    ->where(fn ($query) => $query->where('round', $round)->orWhereNull('round'))
                    ->orderBy('created_at', 'desc')->get();
                foreach ($files as $file) {
                    if (($file->round ?? $file->guessReviewRound()) != $round) continue;
                    $this->downloaded_at = LogAccess::date_user_access_file($this->user_id, $file->id, $this->request_at);
                    if ($this->downloaded_at) break;
                }
            }
        }
        $this->save();
        if (!$this->downloaded_at) return null;
        return substr($this->downloaded_at, 0, 16);
    }

    public function updateReviewEditStartedAt(): ?string
    {
        if ($this->review_edit_started_at) return substr($this->review_edit_started_at, 0, 16);

        $this->review_edit_started_at = LogAccess::date_user_edit_review($this->user_id, $this->id);
        $this->save();
        if (!$this->review_edit_started_at) return null;
        return substr($this->review_edit_started_at, 0, 16);
    }

    public function updateReviewEnteredAt(): ?string
    {
        $scores = Score::where('review_id', $this->id)->orderBy('created_at')->first();
        return $scores ? substr($scores->created_at, 0, 16) : null;
    }
    public function countReviewItems(): int
    {
        return Score::where('review_id', $this->id)->count();
    }
}
