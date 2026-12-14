<x-app-layout>
    <!-- paper.index -->
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight dark:bg-slate-800 dark:text-slate-200">
            {{ __('投稿管理') }}
            <span class="mx-2"></span>
            <x-element.paperid size=2 :paper_id="$paper->id"></x-element.paperid>
            <x-element.category :cat="$paper->category_id">
            </x-element.category>

            <span class="mx-6"></span>
            <x-element.linkbutton
                href="https://scrapbox.io/reviewhub/%E7%B7%A8%E9%9B%86%E9%95%B7%E3%81%AE%E4%BD%9C%E6%A5%AD" color="cyan"
                size="sm" target="_blank">
                編集管理マニュアル (Cosense/Scrapbox)</x-element.linkbutton>

            @php
                $extralinks = \App\Models\ExtraLink::where('role_name', 'ec')->where('is_header', true)->get();
            @endphp
            @foreach ($extralinks as $extralink)
                <span class="mx-2"></span>
                <x-element.linkbutton2 href="{{ $extralink->url ?? '#' }}" color="{{ $extralink->color ?? 'indigo' }}"
                    size="sm" target="_blank">
                    {{ $extralink->label }}</x-element.linkbutton2>
            @endforeach

        </h2>
    </x-slot>
    <style>
        .hidden-content {
            opacity: 0;
            transition: opacity 0.5s ease;
        }
    </style>
    @section('title', 'P' . $paper->id . ' ' . $paper->title)
    @php
        $name_of_managers = \App\Models\Setting::getValue('NAME_OF_MANAGERS');

    @endphp

    @if (session('feedback.success'))
        <x-alert.success>{{ session('feedback.success') }}</x-alert.success>
    @endif
    @if (session('feedback.error'))
        <x-alert.error>{{ session('feedback.error') }}</x-alert.error>
    @endif
    <div class="mx-6 my-2 dark:text-gray-300">
        <x-paper.shoshi_list :paper="$paper" :expand_items="['abst', 'eabst']">
        </x-paper.shoshi_list>
        投稿者：<x-element.login_as :user="$paper->paperowner"></x-element.login_as> ({{ $paper->paperowner?->email }})
        <span class="mx-2"></span>

        <span class="text-sm">投稿連絡用メールアドレス： {{ str_replace("\r\n", ', ', $paper->contactemails) }}</span>

        <span class="mx-2"></span>
        @if ($paper->pdf_file_id != 0)
            <a class="underline text-blue-600 hover:bg-lime-200"
                href="{{ route('file.showhash', ['file' => $paper->pdf_file_id, 'hash' => substr($paper->pdf_file->key, 0, 10), 'fname' => $paper->pdf_file->downloadName()]) }}"
                target="_blank">
                論文PDF ({{ $paper->pdf_file->pagenum }}page)
            </a>
            ({{ $paper->pdf_file->created_at }})
        @else
            No PDF
        @endif
        <span class="mx-2"></span>
        {{-- 著者との掲示板 --}}
        <x-bb.bb_link :submit="$paper->currentsubmit" type="1"></x-bb.bb_link>
        <span class="mx-6"></span>
        <x-element.linkbutton href="{{ route('paper.sendsubmitted', ['paper' => $paper->id]) }}"
            confirm="投稿状況メールを投稿者および投稿連絡用メールアドレスに送信します。よろしいですか？" color="pink" size="xs" target="_self">
            投稿状況メールを代理送信
        </x-element.linkbutton>
        {{-- ロック --}}
        <livewire:paper-lock :paper="$paper" />

        <div class="bg-gray-300 text-sm p-2 mx-2 dark:text-gray-300 dark:bg-gray-500">
            ファイル一覧：
            @foreach ($files as $file)
                <a class="underline text-blue-600 hover:bg-lime-200"
                    href="{{ route('file.showhash', ['file' => $file->id, 'hash' => substr($file->key, 0, 10), 'fname' => $file->downloadName()]) }}"
                    target="_blank"> {{ $file->origname }} </a> {{ $file->created_at }}
                <livewire:file-lock :file="$file" />
                <span class="mx-4"></span>
            @endforeach
        </div>

        <div>
            @php
                // 回答可能(canedit)または参照可能(readonly)
                $enqs = \App\Models\Enquete::needForSubmit($paper);

                // 既存回答
                $eans = \App\Models\EnqueteAnswer::where('paper_id', $paper->id)->get();
                $enqans = [];
                foreach ($eans as $ea) {
                    $enqans[$ea->enquete_id][$ea->enquete_item_id] = $ea;
                }

            @endphp
            <x-element.button id="toggleButton" value="著者が入力したアンケート回答をみる" color="lime"
                onclick="openclose('div_enqans')">
            </x-element.button>

            <div class="hidden-content p-2 bg-lime-100 text-sm dark:bg-lime-900 dark:text-lime-100" style="display:none"
                id="div_enqans">
                @foreach ($enqs['canedit'] as $enq)
                    @can('see_enquete', $enq)
                        <x-enquete.view :enq="$enq" :enqans="$enqans" :inline="true">
                        </x-enquete.view>
                    @endcan
                @endforeach
                @foreach ($enqs['readonly'] as $enq)
                    @can('see_enquete', $enq)
                        <x-enquete.view :enq="$enq" :enqans="$enqans" :inline="true">
                        </x-enquete.view>
                    @endcan
                @endforeach
            </div>
        </div>


        <div class="py-2 px-6">
            <x-element.h1>
                現在の査読ラウンド
                <x-element.component_name type="span">
                    manage
                </x-element.component_name>
            </x-element.h1>
            <div class="block">
                <x-sub.substatus :submit_id="$paper->currentsubmit->id"></x-sub.substatus>
            </div>

            <x-element.button id="toggleButton" value="査読候補者の追加画面をひらく" color="blue"
                onclick="openclose('div_rassign')">
            </x-element.button>

            <div class="hidden-content p-2 bg-cyan-100 dark:bg-cyan-900 dark:text-cyan-100" style="display:none"
                id="div_rassign">
                <div class="py-2 px-6">
                    <x-review.rassign :submit_id="$paper->currentsubmit->id"></x-review.rassign>
                </div>
                <div class="py-2 px-6">
                    <livewire:review-assign :submit_id="$paper->currentsubmit->id" :paper_id="$paper->id"></livewire:review-assign>
                </div>
                <div class="py-2 px-6">
                    <x-role.add_rev :submit_id="$paper->currentsubmit->id"></x-role.add_rev>
                </div>
            </div>
        </div>
        <div class="py-2 px-6">
            <div class="block">
                @php
                    $tasks = $paper->currentsubmit->tasks;
                @endphp
                @foreach ($tasks as $task)
                    <x-task.taskstatus :task="$task"></x-task.taskstatus>
                @endforeach
            </div>

        </div>


        <div class="py-2 px-6">
            <x-element.h1c color="yellow">{{ $name_of_managers }}：
                @foreach ($paper->managers as $user)
                    <x-element.login_as :user="$user"></x-element.login_as>
                    @if ($user->id == Auth::user()->id)
                        <x-role.remove_manager :submit_id="$paper->currentsubmit->id" :user_id="$user->id"></x-role.remove_manager>
                    @endif
                    <span class="mx-2"></span>
                @endforeach
                <x-bb.bb_link :submit="$paper->currentsubmit" type="4"></x-bb.bb_link>
                <span class="mx-2"></span>
                {{-- <x-bb.bb_link :submit="$paper->currentsubmit" type="3"></x-bb.bb_link>
            <span class="mx-2"></span> --}}
                <x-element.linkbutton2 href="{{ route('paper.bb_summary', ['paper' => $paper->id]) }}" color="green"
                    target="_blank">
                    すべての書込みを時系列で見る（やりとり一覧）
                </x-element.linkbutton2>
                <span class="mx-2"></span>
                @can('manage_papermanager', $paper->id)
                    <x-element.linkbutton href="{{ route('paper.manage_papermanager', ['paper' => $paper->id]) }}"
                        color="cyan" size="xs" target="_self">
                        {{ $name_of_managers }}を管理する
                    </x-element.linkbutton>
                @endcan
                @if (count($paper->managers) == 0)
                    <span class="text-red-500">{{ $name_of_managers }}がいません！</span>
                    <x-element.linkbutton href="{{ route('paper.manage_papermanager', ['paper' => $paper->id]) }}"
                        color="cyan" size="xs" target="_self">
                        {{ $name_of_managers }}を追加・管理する
                    </x-element.linkbutton>
                @endif
            </x-element.h1c>
            <livewire:paper-aec :paper="$paper"></livewire:paper-aec>
        </div>

        <div class="py-2 px-6">
            <x-element.h1>
                過去の査読ラウンド
            </x-element.h1>

            @foreach ($paper->submits_desc as $sub)
                @if ($sub->round == $paper->currentsubmit->round)
                    @continue
                @endif

                @if ($sub->ec_decision_at != null)
                    <div class="block">
                        <x-sub.substatus :submit_id="$sub->id" readonly="0" archived="1"></x-sub.substatus>
                    </div>
                @endif
            @endforeach
        </div>

        @can('role_any', 'ec|aec')
            <x-admin.change_paper_id :paper="$paper" />
        @endcan
    </div>

    @push('localjs')
        <script src="/js/jquery.min.js"></script>
        <script src="/js/openclose.js"></script>
    @endpush
</x-app-layout>
