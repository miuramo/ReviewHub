<?php

namespace App\Http\Controllers;

use App\Exports\BiddingResultExportFromView;
use App\Exports\RoleMembersExportFromView;
use App\Models\Category;
use App\Models\Confirm;
use App\Models\MailTemplate;
use App\Models\Paper;
use App\Models\Post;
use App\Models\Review;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Submit;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class RoleController extends Controller
{

    public function top(string $name)
    {
        // if (!Role::checkRoleUser($name, Auth::id())){
        //     abort(403);
        // }
        if (!auth()->user()->can('role', $name)) {
            // 以前、投稿管理者だった方で、現在はRoleがない場合はecがみれる
            if ($name == "ec" && auth()->user()->can('has_managed_papers')) {
                $role = Role::findByIdOrName($name);
                return view('role.top', ["role" => 1])->with(["name" => $name, "role" => $role]);
                // return redirect()->route('role.top', ["role" => "ec"]);
            } else if ($name == "rev" && auth()->user()->can('role', 'meta')) {
                return redirect()->route('role.top', ["role" => "meta"]);
                // reviewerはmetareviewerも見ることができる。
            } else if ($name == "pub" && auth()->user()->can('role', 'web')) {
                return redirect()->route('role.top', ["role" => "web"]);
            } else if ($name == "author") {
                return redirect()->route('paper.index');
            } else {
                abort(403);
            }
        }

        // $role = Role::where("name",$name)->first();
        $role = Role::findByIdOrName($name);
        return view('role/top', ["role" => 1])->with(["name" => $name, "role" => $role]);
    }

    /**
     * 権限の編集
     */
    public function edit(string $name)
    {
        $role = Role::findByIdOrName($name);
        $aboveroles = $role->aboveRoles();
        if (!auth()->user()->can('role_any', $aboveroles)) abort(403);

        $users = $role->users;
        $roles = Role::orderBy("id")->get();
        return view('role.edit', ["role" => $name])->with(compact("users", "role", "roles"));
    }

    /**
     * role.editpost
     */
    public function editpost(Request $req, string $name)
    {
        $role = Role::findByIdOrName($name);
        $aboveroles = $role->aboveRoles();
        if (!auth()->user()->can('role_any', $aboveroles)) abort(403);

        if ($req->has("action") && $req->input("action") == "excel") {
            return Excel::download(new RoleMembersExportFromView($role), "role_{$name}_members.xlsx");
        } else if ($req->has("action") && $req->input("action") == "addterm") {
            // valueがonの要素をあつめる。u_{uid}になっているので、とりだす。
            $target_users = []; // uid (integer) の配列
            foreach ($req->all() as $k => $v) {
                if ($v == 'on' && strpos($k, 'u_') === 0) {
                    $uid = explode("_", $k)[1];
                    if (is_numeric($uid)) $target_users[] = $uid;
                }
            }
            $fiscal_year = $req->input("fiscal_year");
            if ($fiscal_year == null || !is_numeric($fiscal_year)) {
                return redirect()->route('role.edit', ["role" => $name])->with('feedback.error', "年度が選択されていませんでした。");
            }
            $post = Post::find($req->input("post_id"));
            foreach ($target_users as $uuid) {
                $u = User::find($uuid);
                if ($u != null) {
                    Term::firstOrCreate([
                        "user_id" => $uuid,
                        "post_id" => $post->id,
                        "year" => $fiscal_year,
                        "memo" => auth()->user()->id,
                    ]);
                }
            }
            return redirect()->route('role.edit', ["role" => $name])->with('feedback.success', "チェックをいれた人に、「{$fiscal_year}年度 {$post->name}」の役職任期を追加しました。");
        } else if ($req->has("action") && $req->input("action") == "otherroles") {
            // valueがonの要素をあつめる。u_{uid}になっているので、とりだす。
            $target_users = []; // uid (integer) の配列
            foreach ($req->all() as $k => $v) {
                if ($v == 'on' && strpos($k, 'u_') === 0) {
                    $uid = explode("_", $k)[1];
                    if (is_numeric($uid)) $target_users[] = $uid;
                }
            }
            $target_roles = []; // Roleオブジェクト の配列
            foreach ($req->all() as $kk => $vv) {
                if ($vv == 'on' && strpos($kk, 'ROLE_') === 0) {
                    $kkary = explode("_", $kk);
                    if (isset($kkary[1])) {
                        $rid = $kkary[1];
                        if (is_numeric($rid)) $target_roles[] = Role::find($rid);
                    }
                }
            }
            foreach ($target_users as $uuid) {
                $u = User::find($uuid);
                if ($u != null) {
                    foreach ($target_roles as $tRole) {
                        if ($tRole->containsUser($uuid)) continue;
                        $u->roles()->attach($tRole);
                    }
                }
            }
            return redirect()->route('role.edit', ["role" => $name])->with('feedback.success', "他のRoleを追加しました。");
        } else if ($req->has("action") && $req->input("action") == "addtemplate") {
            // valueがonの要素をあつめる。u_{uid}になっているので、とりだす。
            $target_users = [];
            foreach ($req->all() as $k => $v) {
                if ($v == 'on' && strpos($k, 'u_') === 0) {
                    $uid = explode("_", $k)[1];
                    if (is_numeric($uid)) $target_users[] = $uid;
                }
            }
            if (count($target_users) > 0) {
                $targetmt = MailTemplate::find($req->input("mailtemplate"));
                if ($targetmt == null) {
                    return redirect()->route('role.edit', ["role" => $name])->with('feedback.error', "雛形が選択されていませんでした。");
                }
                $mt = $targetmt->replicate();
                $mt->from = "[:MAILFROM:]";
                $mt->to = "userid(" . implode(", ", $target_users) . ")";
                $mt->user_id = auth()->user()->id;
                $mt->lastsent = null;
                $mt->updated_at = date("Y-m-d H:i:s");
                $mt->save();

                return redirect()->route('mt.index',)->with('feedback.success', "指定したユーザに送信する雛形(ID: {$mt->id})を作成しました。");
            }
            return redirect()->route('role.edit', ["role" => $name])->with('feedback.error', "送信予定のユーザにチェックをいれてください。");
        } else if ($req->has("action") && $req->input("action") == "mailsend") {
            // valueがonの要素をあつめる。u_{uid}になっているので、とりだす。
            $target_users = [];
            foreach ($req->all() as $k => $v) {
                if ($v == 'on' && strpos($k, 'u_') === 0) {
                    $uid = explode("_", $k)[1];
                    if (is_numeric($uid)) $target_users[] = $uid;
                }
            }
            if (count($target_users) > 0) {
                MailTemplate::bundleUser($target_users, $req->input("subject"), $req->input("body"));
                return redirect()->route('role.edit', ["role" => $name])->with('feedback.success', "メールを送信しました。");
            }
            return redirect()->route('role.edit', ["role" => $name])->with('feedback.error', "メールを送信するユーザにチェックをいれてください。");
        } else if ($req->has("action") && $req->input("action") == "removerole") {
            $target_users = [];
            foreach ($req->all() as $k => $v) {
                if ($v == 'on' && strpos($k, 'u_') === 0) {
                    $uid = explode("_", $k)[1];
                    if (is_numeric($uid)) $target_users[] = $uid;
                }
            }
            if (count($target_users) === 0) {
                return redirect()->route('role.edit', ["role" => $name])->with('feedback.error', "脱退させるユーザにチェックをいれてください。");
            }
            foreach ($target_users as $uuid) {
                $u = User::find($uuid);
                if ($u != null) {
                    $u->roles()->detach($role);
                }
            }
            return redirect()->route('role.edit', ["role" => $name])->with('feedback.success', count($target_users) . "人を Role『{$role->desc}』から脱退させました。");
        } else if ($req->has("action") && $req->input("action") == "adduser") {
            $adduser = $req->input("adduser");
            $lines = explode("\n", $adduser);
            $lines = array_map("trim", $lines);
            foreach ($lines as $line) {
                $line = str_replace("（", "(", $line);
                $line = str_replace("）", ")", $line);
                $line = str_replace("(", "\t", $line);
                $line = str_replace(")", "\t", $line);
                $ary = explode("\t", $line);
                $ary = array_map("trim", $ary);
                if (count($ary) == 3) {
                    $uu = User::where("email", $ary[2])->first();
                    if ($uu == null) {
                        $uu = User::factory()->create([
                            'name' => $ary[0],
                            'affil' => $ary[1],
                            'email' => $ary[2],
                            'password' => Hash::make(Str::random(10)),
                        ]);
                    }
                    // auto_role_member でRoleがつくかもしれないので、チェックする。
                    $role = Role::findByIdOrName($name);
                    if (!$role->containsUser($uu->id)) { // ふくまれていなければ
                        $uu->roles()->attach($role);
                    }
                } else if (count($ary) == 1) {
                    $u = User::where("email", $ary[0])->first();
                    if ($u != null) {
                        $role = Role::findByIdOrName($name);
                        if (!$role->containsUser($u->id)) { // ふくまれていなければ
                            $u->roles()->attach($role);
                        }
                    }
                }
            }
            return redirect()->route('role.edit', ["role" => $name]);
        }
    }

    /**
     * ユーザの追加（editpostからもできるが、メタ等がつかいやすいように）
     * 必要事項：role, user, affil, email, redirect_page
     */
    public function adduser(Request $req)
    {
        if (!auth()->user()->can('role_any', 'meta|ec|aec|rev')) abort(403);
        $role = Role::findByIdOrName($req->input("role"));
        $user = str_replace("　", " ", $req->user);
        // 半角スペースが２つ以上連続していたら、半角スペース１つにする。
        $user = preg_replace('/\s+/', ' ', $user);
        $affil = $req->affil;
        $email = str_replace("＠", "@", $req->email);
        $user = trim($user);
        $affil = trim($affil);
        $email = trim($email);
        // メールアドレスが正しい形式かどうかチェックする
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('feedback.error', 'メールアドレスの形式が正しくありません');
        }
        $u = User::where("email", $email)->first();
        if ($u == null) {
            if ($user == "" || $affil == "" || $email == "") {
                if ($req->has("submit_id")) {
                    return redirect()->route('paper.manage', ['paper' => Submit::find($req->input("submit_id"))->paper])->with('feedback.error', 'ユーザ情報が不足しています (査読者の新規作成に失敗しました)');
                }
                // もし、$user に半角スペースが1つも含まれていなければ、リダイレクトする
                if (strpos($user, " ") === false) {
                    if ($req->has("submit_id")) {
                        return redirect()->route('paper.manage', ['paper' => Submit::find($req->input("submit_id"))->paper])->with('feedback.error', 'ユーザ名に半角スペースが含まれていません (査読者の新規作成に失敗しました)');
                    }
                    return back()->with('feedback.error', 'ユーザ名に半角スペースが含まれていません (査読者の新規作成に失敗しました)');
                }
                return back()->with('feedback.error', 'ユーザ情報が不足しています (査読者の新規作成に失敗しました)');
            }
            $u = User::factory()->create([
                'name' => $user,
                'affil' => $affil,
                'email' => $email,
                'password' => Hash::make(Str::random(10)),
            ]);
        }
        if (!$role->containsUser($u->id)) { // ふくまれていなければ
            $u->roles()->attach($role);
        }
        if ($req->has("submit_id")) { // 査読者の新規作成と同時に、査読割り当てをする場合
            $sub = Submit::find($req->input("submit_id"));
            if ($sub != null) {
                Review::review_assign($sub->id, $u->id,  $req->input('target'));
                return redirect()->route('paper.manage', ['paper' => Submit::find($req->input("submit_id"))->paper])->with('feedback.success', "査読者（{$user}）を新規作成し、候補者に追加しました");
            } else {
                return back()->with('feedback.error', 'Submitが見つかりませんでした (査読者の新規作成に失敗しました)');
            }
        }
        return back()->with('feedback.success', "査読者（{$user}）を新規作成しました");
        // return redirect($req->input("redirect_page"))->with('feedback.success', 'ユーザを追加しました');
    }

    public function leave(Role $role, User $user)
    {
        $aboveroles = $role->aboveRoles();
        if (!auth()->user()->can('role_any', $aboveroles)) abort(403);

        $user->roles()->detach($role);
        return redirect()->route('role.edit', ["role" => $role->name]);
    }

    /**
     * 査読割り当て
     */
    public function revassign(Role $role, Category $cat)
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        // 査読者がBiddingしてくれない場合もあるので、ここで抽出しておく。
        Review::extractAllCoAuthorRigais();

        $reviewers = $role->users;
        $roles = Role::where("name", "like", "%rev")->get();
        $papers = $cat->paperswithpdf;
        $cats = Category::select('id', 'name')->get()->pluck('name', 'id')->toArray();
        return view('role.revassign', ["role" => $role, "cat" => $cat])->with(compact("reviewers", "role", "roles", "cat", "papers", "cats"));
    }

    public function revassignpost(Request $req, Role $role, Category $cat)
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        if ($req->has("paper_id") && $req->has("user_id") && $req->has("status")) {
            $data = $req->validate([
                'paper_id' => 'required|integer',
                'user_id' => 'required|integer|exists:users,id',
                'status' => 'required|integer|in:0,1,2',
            ]);
            $status = $data['status'];
            $paper_id = $data['paper_id'];
            $user_id = $data['user_id'];
            $paper = Paper::where('category_id', $cat->id)->findOrFail($paper_id);
            $submit = $paper->currentsubmit;
            abort_unless($submit, 422, '現在の投稿が見つかりません。');
            abort_unless(Review::review_assign($submit->id, $user_id, $status), 409, 'すでに査読者が割り当てられています。');
            $colors = ["teal", "cyan", "red"];
            if ($status == 0) return "";
            return "<span class=\"text-2xl text-{$colors[$status]}-500\">★</span>";
        } else {
            return "FAILED";
        }
    }

    public function revassign_excel(Role $role, Category $cat)
    {
        if (!auth()->user()->can('role_any', 'ec')) abort(403);
        Review::extractAllCoAuthorRigais();
        // $reviewers = $role->users;
        // $roles = Role::where("name", "like", "%rev")->get();
        // $papers = $cat->paperswithpdf;
        // $cats = Category::select('id', 'name')->get()->pluck('name', 'id')->toArray();
        return Excel::download(new BiddingResultExportFromView($cat, $role), "bidding_{$cat->name}.xlsx");
    }

    public function index()
    {
        if (!auth()->user()->can('role_any', 'ec|aec|rev|meta|admin|manager|brev')) abort(403);
        $roles = Role::orderBy("id")->get();
        return view('role.index')->with(compact("roles"));
    }

    /** 本人が自発的に、投稿管理者から外れる */
    public function remove_manager(Request $req)
    {
        $name_of_managers = \App\Models\Setting::getValue("NAME_OF_MANAGERS");
        // info($req->all());
        if (auth()->id() != $req->input('user_id')) {
            return redirect()->route('role.top', ['role' => 'ec'])->with('feedback.error', "他者を{$name_of_managers}から外すことはできません");
        }
        $paper = Paper::find($req->input('paper_id'));
        $paper->managers()->detach($req->input('user_id'));
        $paper->save();

        return redirect()->route('role.top', ['role' => 'ec'])->with('feedback.success', "{$name_of_managers}を脱退しました。" . sprintf(env('PID_FORMAT', '%04d'), $req->input('paper_id')) . "の状況は今後参照できなくなります。");
    }
    /** managerが他者を強制的に投稿管理者から外す */
    public function remove_manager_force(Request $req)
    {
        if (!auth()->user()->can('role_any', 'ec|manager')) abort(403, 'manager権限が必要です');
        $name_of_managers = \App\Models\Setting::getValue("NAME_OF_MANAGERS");
        $paper = Paper::find($req->input('paper_id'));
        if (!auth()->user()->can('manage_papermanager', $paper)) {
            return back()->with('feedback.error', "この論文の{$name_of_managers}を外す権限がありません。");
        }
        $paper->managers()->detach($req->input('user_id'));
        $paper->save();
        $user = User::find($req->input('user_id'));
        return back()->with('feedback.success', "{$user->name}さんを{$name_of_managers}から外しました。");
    }
    /** managerが他者を強制的に投稿管理者に追加する */
    public function add_manager_force(Request $req)
    {
        if (!auth()->user()->can('role_any', 'ec|manager')) abort(403, 'manager権限が必要です');
        $name_of_managers = \App\Models\Setting::getValue("NAME_OF_MANAGERS");
        $paper = Paper::find($req->input('paper_id'));
        if (!auth()->user()->can('manage_papermanager', $paper)) {
            // もし、現在の論文に誰も投稿管理者がいなければ、例外的に追加する。
            if ($paper->managers()->count() == 0) {
                $paper->managers()->attach($req->input('user_id'));
                $paper->save();
                $user = User::find($req->input('user_id'));
                return back()->with('feedback.success', "{$user->name}さんを{$name_of_managers}に追加しました。（この論文には{$name_of_managers}が一人もいなかったため、例外的に追加されました）");
            }
            return back()->with('feedback.error', "この論文の{$name_of_managers}に追加する権限がありません。");
        }
        $paper->managers()->attach($req->input('user_id'));
        $paper->save();
        $user = User::find($req->input('user_id'));
        return back()->with('feedback.success', "{$user->name}さんを{$name_of_managers}に追加しました。");
    }

    /**
     * Ajax search からのRoleへのユーザ追加
     */
    public function add_to_role(string $name, int $uid)
    {
        $role = Role::findByIdOrName($name, null);
        $aboveroles = $role->aboveRoles();
        if (!auth()->user()->can('role_any', $aboveroles)) abort(403);
        if (is_numeric($uid)) {
            $u = User::find($uid);
            if ($u != null) {
                $u->roles()->syncWithoutDetaching($role);
                // $u->syncRolesWithLogging([$role]);
            }
            return redirect()->route('role.edit', ["role" => $name]);
        }
    }
}
