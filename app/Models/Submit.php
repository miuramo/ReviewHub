<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Submit extends MetaModel
{
    use HasFactory;

    protected $fillable = [
        'psessionid',
        'aec_id',
        'canceled',
        'orderint',
        'accept_id',
        'category_id',
        'paper_id',
    ];

    protected $with = ['aec'];

    public function accept()
    {
        return $this->belongsTo(Accept::class); // 逆はbelongsTo
    }

    public function paper()
    {
        return $this->belongsTo(Paper::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class, 'submit_id')->orderBy('target', 'desc');
    }

    public function rejected_reviews()
    {
        $rev = Review::withTrashed()->where('submit_id', $this->id)->whereNotNull('deleted_at')->get();

        return $rev;
    }

    public function aec()
    {
        return $this->belongsTo(User::class, 'aec_id');
    }

    public function aecrep()
    {
        return $this->reviews()->where('target', 2)->first();
    }

    public function meta()
    {
        return $this->reviews()->where('target', 1)->first();
    }

    public function rev1()
    {
        return $this->reviews()->where('target', 0)->first();
    }

    public function rev2()
    {
        return $this->reviews()->where('target', 0)->skip(1)->first();
    }

    public function rev3()
    {
        return $this->reviews()->where('target', 0)->skip(2)->first();
    }

    public function tasks()
    {
        return $this->hasMany(Task::class, 'submit_id');
    }

    public function isAssigned(string $rollname): bool
    {
        // まずは、該当するWorkflowを取得
        $workflow = Workflow::where('object', $rollname)->first();
        // 次に、そのWorkflowに対応するTaskを取得
        $task = Task::where('submit_id', $this->id)->where('workflow_id', $workflow->id)->where('approved', 1)->first();
        // Taskが存在しない場合は、割り当てられていない
        if ($task == null) {
            return false;
        }

        // Taskが存在する場合は、object_idが設定されているかどうかを返す
        return true;
    }

    /**
     * 最終判定のresultを取得する
     */
    public function getReviewResult(string $key): ?string
    {
        $vpid = Viewpoint::where('name', $key)->where('category_id', $this->category_id)->first()->id;
        $revids = $this->reviews->pluck('id');
        $score = Score::where('viewpoint_id', $vpid)->whereIn('review_id', $revids)->first();
        if ($score == null) {
            return null;
        }

        return $score->valuestr;
    }

    /**
     * 著者に帰る査読結果のURLを生成する
     */
    public function url_reviewresult_for_author(): string
    {
        return route('paper.review', ['sub' => $this->id, 'token' => $this->paper->token()]);
    }

    // public function init_reviews(): void
    // {
    // }

    /**
     * デフォルトのワークフローから、タスク群を生成する
     */
    public function newTasks()
    {
        $numtasks = Task::where('submit_id', $this->id)->count();
        if ($numtasks == 0) {
            Workflow::createTasks($this);
        }
    }

    public function heads()
    {
        $fs = ['resubmit_until', 'submitted_at', 'receiptsent_at', 'accept_id', 'ec_decision_at', 'notify_at'];
        // $fs に該当する、schema comment を取得
        $heads = [];
        $comments = $this->get_table_comments();
        foreach ($fs as $f) {
            $heads[$f] = $comments[$f] ?? $f;
        }

        return $heads;
    }

    /**
     * この査読のトークンを生成（査読者同士の参照用）
     */
    public function token()
    {
        return sha1($this->id.$this->paper_id.$this->category_id.$this->created_at);
    }

    /**
     * ReviewController.score_summary で使う。
     */
    public static function subs_by_judge(array $judge_ids, string $ord = 'round')
    {
        $subs = Submit::with('paper')->whereHas('accept', function ($query) use ($judge_ids) {
            $query->whereIn('judge', $judge_ids);
        })->orderBy($ord)->get();

        return $subs;
    }

    public static function subs_accepted(int $cat_id, string $ord = 'orderint')
    {
        $subs = Submit::with('paper')->where('category_id', $cat_id)->whereHas('accept', function ($query) {
            $query->where('judge', '>', 0);
        })->orderBy($ord)->get();

        return $subs;
    }

    public static function subs_accepted_notpublished(array $cat_ids, bool $published = false, string $ord = 'orderint')
    {
        $subs = Submit::with('paper')->whereIn('category_id', $cat_ids)->whereHas('accept', function ($query) {
            $query->where('judge', '>', 0);
        })->whereHas('paper', function ($query) use ($published) {
            $query->where('published', $published);
        })->orderBy($ord)->get();

        return $subs;
    }

    public static function subs_all(int $cat_id, string $ord = 'orderint')
    {
        $subs = Submit::with('paper')->where('category_id', $cat_id)->whereNot('paper_id', 0)->orderBy($ord)->get();

        return $subs;
    }

    /**
     * このSubmitに関連するReviewの点数を更新する
     */
    public function updateScoreStat()
    {
        // まず、このSubmitに関連するReviewを取得
        $scores = Score::whereHas('viewpoint', function ($query) {
            $query->where('weight', 1);
        })->whereIn('review_id', $this->reviews->pluck('id'))->pluck('value')->toArray();
        $sum = array_sum($scores);
        if (count($scores) > 0) {
            $mean = $sum / count($scores);
            $this->score = $mean;
            $this->stddevscore = sqrt(array_sum(array_map(function ($value) use ($mean) {
                return pow($value - $mean, 2);
            }, $scores)) / count($scores));
        } else {
            $this->score = null;
            $this->stddevscore = null;
        }
        $this->save();
    }

    /**
     * すべてのSubmitの点数統計(score, stddevscore)を更新する
     */
    public static function updateAllScoreStat()
    {
        $subs = Submit::all();
        foreach ($subs as $sub) {
            $sub->updateScoreStat();
        }
    }

    public function updateCurrentDecision()
    {
        $result = $this->getReviewResult('result');
        // $this->accept_id を、 result の文字列に応じて、Acceptのidに設定する
        if ($result == null) {
            $this->accept_id = 5;
        } else {
            $accept = Accept::where('name', $result)->first();
            if ($accept) {
                $this->accept_id = $accept->id;
            } else {
                $this->accept_id = 5;
            }
        }
        $this->save();
        // $accept->judgeを、statuses.id に合わせる。 9なら査読結果通知済み→再投稿、10なら採録決定、11なら不採録決定、12なら取り下げ

        // if (strpos($result, "条件付き") !== false) {
        //     $this->accept_id = 2; //条件付き
        // } elseif (strpos($result, "採") === 0) {
        //     $this->accept_id = 1; //採録
        // } elseif (strpos($result, "不") === 0) {
        //     $this->accept_id = 6; //不採録
        // } elseif (strpos($result, "取り下げ") === 0) {
        //     $this->accept_id = 7; //取り下げ（勝手に増やさない。不採録+1にしている理由は、statusの11不採録,12取り下げに合わせるため）
        // }
    }

    public function setDecision()
    {
        // define('STATUS_ACCEPTED', 10); // TODO: 定数を適切な場所に移動、設定を読み込むかDBで「採録」がある行から取得する
        if ($this->accept_id == 0) { // 未定義
            return;
        }
        $accept = Accept::find($this->accept_id);
        if ($accept == null) {
            return;
        }
        $this->updateCurrentDecision();
        $this->paper->lockAll(true); // これまでのファイルはロックする。
        $this->paper->archiveAll(true);

        $this->paper->lockMe($accept->do_lock); // 採録のあと、最終ファイルをUpしてもらうならfalseにする。
        $this->paper->status_id = $accept->status_id; // 9にすると、査読結果通知済み。10にすると採録決定。11にすると不採録決定。12にすると取り下げ
        $this->paper->save();
        $this->ec_decision_at = now();
        $this->save();
        // if ($this->accept_id == 2) { // 条件付きの場合
        //     // そのうえで、新しいファイルをアップロード可能にする(false=Paperロック解除)
        //     $this->paper->lockMe(false);
        //     $this->paper->status_id = 9; //査読結果通知済み
        //     $this->paper->save();
        // } else if ($this->accept_id == 1) { // 採録の場合
        //     // そのうえで、新しいファイルをアップロード可能にする(false=Paperロック解除)
        //     $this->paper->lockMe(false);
        //     $this->paper->status_id = STATUS_ACCEPTED; //採録決定
        //     $this->paper->save();
        // } else { // 不採録の場合 (以前は 6 or 7)
        //     $this->paper->lockMe(true);
        //     $this->paper->status_id = 9; //査読結果通知済み
        //     $this->paper->save();
        // }
    }

    public function lockReviews()
    {
        foreach ($this->reviews as $review) {
            $review->lockMe(true);
        }
    }

    public function judge()
    {
        $revout = ['？', '？', '？']; // 0
        foreach ($this->reviews as $review) {
            if (isset($revout[$review->target]) && $revout[$review->target] != '？') {
                $revout[$review->target] .= '＋'.mb_substr($review->judge(), 0, 1);
            } else {
                $revout[$review->target] = mb_substr($review->judge(), 0, 1);
            }
        }

        return $revout[0].'→'.$revout[1].' ⇒ '.($revout[2] ?? '？');
    }

    /**
     * リマインダ用のチェック
     */
    public function warningsForReminder()
    {
        $warnings = [];
        if ($this->previous_submit_id) {
            return $warnings;
        } // すでに終わっている
        if ($this->notify_at) {
            return $warnings;
        } // すでに通知済み
        if ($this->canceled) {
            return $warnings;
        } // キャンセル済み
        $paper = Paper::find($this->paper_id);
        if ($paper === null) {
            return $warnings;
        } // 論文が存在しない
        if ($paper->status_id < 2 || $paper->status_id > 9) { // 完了している
            return $warnings;
        }
        // もし submitted_at があり、receiptsent_at が null なら、受付通知が未送信
        if ($this->submitted_at && $this->receiptsent_at === null) {
            $warnings[] = '受付通知が未送信です';
        } elseif ($this->resubmit_until && $this->submitted_at === null && $this->resubmit_until < now()) {
            $warnings[] = '（著者）再提出期限を過ぎています';
        }

        return $warnings;
    }

    /**
     * タスクに関連した警告を取得する。締め切りが近いものに限っている。
     */
    public function warningsByTask(): array
    {
        $warnings = [];
        $tasks = $this->tasks->where('workflow_id', 4);
        foreach ($tasks as $task) {
            if ($task->review_id === null) {
                $task->review();
                $task->unsetRelation('review');
            }
        }
        $tasks->loadMissing('review.user');

        foreach ($tasks as $task) {
            $one_day_from_now = now()->addDays(1); // 1日後の日時を取得
            if ($task->due_date && $task->due_date < $one_day_from_now) {
                if ($task->review === null) {
                    $warnings[] = '(査読未設定)';

                    continue;
                }
                $desc = $task->get_description();
                if (strlen($desc) > 2) {
                    $warnings[] = ($task->review->user->name ?? '(不明)').'様へ：'.$desc;
                }
            }
        }
        return $warnings;
    }
}
