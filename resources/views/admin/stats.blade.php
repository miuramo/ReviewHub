<x-app-layout>

    <x-slot name="header">
        <div class="mb-4">
            {{-- <x-element.linkbutton href="{{ route('role.top', ['role' => 'ec']) }}" color="gray" size="sm">
                &larr; 編集長 Topに戻る
            </x-element.linkbutton> --}}
        </div>
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('統計情報') }}
        </h2>
    </x-slot>

    <div class="py-2 px-6">
        @foreach ([['title' => '現在の担当分（開始前・進行中）', 'review_stats' => $current_review_stats, 'aec_stats' => $current_aec_stats], ['title' => '過去の担当分（完了済み）', 'review_stats' => $past_review_stats, 'aec_stats' => $past_aec_stats]] as $table)
            <h3 class="font-semibold text-lg mt-4 mb-2">{{ $table['title'] }}</h3>
            <table class="stats-table border-collapse border border-gray-300 mb-6">
                <thead>
                    <tr class="bg-slate-300">
                        @foreach (['氏名', '所属', '査読', 'メタ査読', '最終判定', '担当幹事件数'] as $heading)
                            <th class="px-2 py-1" scope="col">
                                <button type="button" class="hover:underline">
                                    {{ $heading }} <span aria-hidden="true">↕</span>
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user_id => $user)
                        @if (isset($table['review_stats'][$user_id]) || isset($table['aec_stats'][$user_id]))
                            @php($counts = $table['review_stats']->get($user_id, collect()))
                            <tr class="odd:bg-slate-50 odd:dark:bg-slate-600 even:bg-slate-200 even:dark:bg-slate-700 hover:bg-yellow-50">
                                <td class="px-2 py-1 text-center">{{ $user->name }}</td>
                                <td class="px-2 py-1 text-center">{{ $user->affil }}</td>
                                <td class="px-2 py-1 text-center">{{ $counts->get(0, 0) }}</td>
                                <td class="px-2 py-1 text-center">{{ $counts->get(1, 0) }}</td>
                                <td class="px-2 py-1 text-center">{{ $counts->get(2, 0) }}</td>
                                <td class="px-2 py-1 text-center">{{ $table['aec_stats']->get($user_id, 0) }}</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </div>

    @push('localjs')
        <script>
            document.querySelectorAll('.stats-table').forEach((table) => {
                const headers = Array.from(table.querySelectorAll('thead th'));
                const body = table.tBodies[0];
                const collator = new Intl.Collator('ja', { numeric: true });

                headers.forEach((header, index) => {
                    header.querySelector('button').addEventListener('click', () => {
                        const ascending = header.getAttribute('aria-sort') !== 'ascending';
                        const rows = Array.from(body.rows);
                        rows.sort((a, b) => {
                            const left = a.cells[index].textContent.trim();
                            const right = b.cells[index].textContent.trim();
                            const result = index >= 2 ? Number(left) - Number(right) : collator.compare(left, right);
                            return ascending ? result : -result;
                        });
                        headers.forEach((item) => {
                            item.removeAttribute('aria-sort');
                            item.querySelector('span').textContent = '↕';
                        });
                        header.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                        header.querySelector('span').textContent = ascending ? '↑' : '↓';
                        rows.forEach((row) => body.appendChild(row));
                    });
                });
            });
        </script>
    @endpush

</x-app-layout>
