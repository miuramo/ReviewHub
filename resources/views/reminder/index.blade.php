<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight dark:bg-slate-800 dark:text-slate-400">
            警告一覧
        </h2>
    </x-slot>

    <div class="mx-2 my-4 space-y-6">
        <div>
            <x-element.linkbutton href="{{ route('role.top', ['role' => 'admin']) }}" color="gray" size="sm">
                &larr; admin に戻る
            </x-element.linkbutton>
        </div>

        <section>
            <h3 class="mb-2 text-lg font-bold text-gray-800 dark:text-gray-200">
                投稿・再提出の警告
                <span class="ml-2 text-sm font-normal">({{ $warnings_submits->count() }}件)</span>
            </h3>

            @if ($warnings_submits->isEmpty())
                <div class="rounded bg-green-100 p-4 dark:bg-green-900">
                    警告はありません。
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table-auto w-full">
                        <thead>
                            <tr class="bg-amber-200 dark:bg-amber-700">
                                <th class="px-3 py-2">Submit ID</th>
                                <th class="px-3 py-2">論文</th>
                                <th class="px-3 py-2">警告</th>
                                <th class="px-3 py-2">(action)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($warnings_submits as $item)
                                @php($submit = $item['submit'])
                                <tr class="{{ $loop->iteration % 2 === 0 ? 'bg-amber-50 dark:bg-amber-400' : 'bg-white dark:bg-amber-300' }}">
                                    <td class="px-3 py-2 text-center">{{ $submit->id }}</td>
                                    <td class="px-3 py-2">
                                        <x-element.paperid :paper_id="$submit->paper_id" />
                                        <div class="mt-1 text-sm">{{ $submit->paper?->title ?? '論文が見つかりません' }}</div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <ul class="list-disc space-y-1 pl-5">
                                            @foreach ($item['warnings'] as $warning)
                                                <li class="text-red-700 dark:text-red-950">{{ $warning }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        @if ($submit->paper)
                                            <x-element.linkbutton2
                                                href="{{ route('paper.manage', ['paper' => $submit->paper_id]) }}"
                                                color="blue"
                                                size="xs">
                                                管理
                                            </x-element.linkbutton2>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section>
            <h3 class="mb-2 text-lg font-bold text-gray-800 dark:text-gray-200">
                担当幹事・メタ査読者の警告
                <span class="ml-2 text-sm font-normal">({{ $warning_aecmetaassign->count() }}件)</span>
            </h3>

            @if ($warning_aecmetaassign->isEmpty())
                <div class="rounded bg-green-100 p-4 dark:bg-green-900">
                    警告はありません。
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table-auto w-full">
                        <thead>
                            <tr class="bg-orange-200 dark:bg-orange-700">
                                <th class="px-3 py-2">論文</th>
                                <th class="px-3 py-2">警告</th>
                                <th class="px-3 py-2">(action)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($warning_aecmetaassign as $item)
                                @php($paper = $item['paper'])
                                <tr class="{{ $loop->iteration % 2 === 0 ? 'bg-orange-50 dark:bg-orange-400' : 'bg-white dark:bg-orange-300' }}">
                                    <td class="px-3 py-2">
                                        <x-element.paperid :paper_id="$paper->id" />
                                        <div class="mt-1 text-sm">{{ $paper->title }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-sm">
                                        <ul class="list-disc space-y-1 pl-5">
                                            @foreach ($item['warnings'] as $warning)
                                                <li class="text-red-700 dark:text-red-950">{{ $warning }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <x-element.linkbutton2
                                            href="{{ route('paper.manage', ['paper' => $paper->id]) }}"
                                            color="gray"
                                            size="xs">
                                            管理
                                        </x-element.linkbutton2>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
