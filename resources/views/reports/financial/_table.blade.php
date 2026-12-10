@php
    $columns = $result['columns'];
    $formatValue = function (array $column, mixed $value): string {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($column['type']) {
            'money' => number_format((float) $value, 2, ',', '.'),
            'int' => number_format((int) $value, 0, ',', '.'),
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y'),
            default => (string) $value,
        };
    };
@endphp
<div class="overflow-x-auto rounded-xl border border-[#d7dfd8] bg-white">
    <table class="w-full min-w-[720px] text-left text-xs">
        <thead class="sticky top-0 bg-[#192522] uppercase tracking-wider text-white">
            <tr>
                @foreach ($columns as $column)
                    <th scope="col" class="p-3 {{ in_array($column['type'], ['money', 'int'], true) ? 'text-right' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-[#e6ede8]">
            @forelse ($result['rows'] as $row)
                @php
                    $kind = $row['_kind'] ?? null;
                    $rowClass = match ($kind) {
                        'header' => 'bg-[#edf7f4] font-bold text-[#192522]',
                        'subtotal' => 'bg-[#f8faf8] font-bold text-[#192522]',
                        'total' => 'bg-[#e1f0eb] font-black text-[#192522]',
                        default => 'odd:bg-white even:bg-[#fbfcfb] text-[#3f4d47]',
                    };
                @endphp
                <tr class="{{ $rowClass }}">
                    @foreach ($columns as $column)
                        @php $value = $row[$column['key']] ?? null; @endphp
                        <td class="p-3 {{ in_array($column['type'], ['money', 'int'], true) ? 'text-right tabular-nums' : '' }} {{ $column['type'] === 'money' && is_numeric($value) && $value < 0 ? 'text-red-600' : '' }}">{{ $formatValue($column, $value) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="p-8 text-center text-[#71807a]">No hay información para los filtros seleccionados.</td></tr>
            @endforelse
        </tbody>
        @if (! empty($result['totals']) && count($result['rows']) > 0)
            <tfoot class="bg-[#e1f0eb] font-black text-[#192522]">
                <tr>
                    @foreach ($columns as $column)
                        <td class="p-3 {{ in_array($column['type'], ['money', 'int'], true) ? 'text-right tabular-nums' : '' }}">
                            @if ($loop->first)
                                TOTAL
                            @elseif (array_key_exists($column['key'], $result['totals']))
                                {{ number_format((float) $result['totals'][$column['key']], 2, ',', '.') }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</div>
