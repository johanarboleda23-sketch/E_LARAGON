<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div><p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">Reportes financieros</p><h2 class="mt-1 text-2xl font-black text-[#192522]">Caja / Bancos</h2></div>
            <a href="{{ route('reports.index') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">← Reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-7xl">
            <form method="GET" action="{{ route('reports.cash-bank') }}" class="grid gap-3 rounded-lg border border-[#d7dfd8] bg-white p-5 md:grid-cols-4">
                <label class="text-xs font-bold text-[#52635b]">Desde<input type="date" name="from" value="{{ $dateFrom }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                <label class="text-xs font-bold text-[#52635b]">Hasta<input type="date" name="to" value="{{ $dateTo }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                <label class="text-xs font-bold text-[#52635b]">Cuenta
                    <select name="payment_method_id" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                        <option value="">Seleccione caja o banco</option>
                        @foreach ($banks as $bank)<option value="{{ $bank->id }}" @selected($selected?->id === $bank->id)>Banco · {{ $bank->name }}{{ $bank->account_number ? ' · '.$bank->account_number : '' }}</option>@endforeach
                        @foreach ($cash as $method)<option value="{{ $method->id }}" @selected($selected?->id === $method->id)>Caja · {{ $method->name }}</option>@endforeach
                    </select>
                </label>
                <button class="mt-auto rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white">Consultar</button>
            </form>

            <div class="mt-6 grid gap-5 lg:grid-cols-[300px_1fr]">
                <section class="rounded-lg border border-[#d7dfd8] bg-white p-4">
                    <h2 class="text-sm font-black text-[#192522]">Cuentas guardadas</h2>
                    <h3 class="mt-4 text-[10px] font-bold uppercase text-[#71807a]">Bancos</h3>
                    <div class="mt-2 divide-y divide-[#e6ede8]">
                        @forelse ($banks as $bank)
                            <a href="{{ route('reports.cash-bank', ['payment_method_id' => $bank->id, 'from' => $dateFrom, 'to' => $dateTo]) }}" class="block py-3">
                                <strong class="block text-sm text-[#192522]">{{ $bank->bank_name ?: $bank->name }}</strong>
                                <span class="text-xs text-[#71807a]">{{ $bank->account_number ?: $bank->account?->code }}</span>
                            </a>
                        @empty
                            <p class="py-3 text-xs text-[#71807a]">No hay bancos configurados.</p>
                        @endforelse
                    </div>
                    <h3 class="mt-4 text-[10px] font-bold uppercase text-[#71807a]">Caja / efectivo</h3>
                    <div class="mt-2 divide-y divide-[#e6ede8]">
                        @forelse ($cash as $method)
                            <a href="{{ route('reports.cash-bank', ['payment_method_id' => $method->id, 'from' => $dateFrom, 'to' => $dateTo]) }}" class="block py-3">
                                <strong class="block text-sm text-[#192522]">{{ $method->name }}</strong>
                                <span class="text-xs text-[#71807a]">{{ $method->account?->code ?: 'Sin cuenta PUC' }}</span>
                            </a>
                        @empty
                            <p class="py-3 text-xs text-[#71807a]">No hay efectivo configurado.</p>
                        @endforelse
                    </div>
                </section>

                <section class="rounded-lg border border-[#d7dfd8] bg-white p-5">
                    @if ($selected)
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div><p class="text-xs font-bold uppercase text-[#71807a]">Detalle contable</p><h2 class="mt-1 text-xl font-black text-[#192522]">{{ $selected->bank_name ?: $selected->name }}{{ $selected->account_number ? ' · '.$selected->account_number : '' }}</h2></div>
                            <div class="text-right"><p class="text-xs text-[#71807a]">Saldo del período</p><p class="text-2xl font-black {{ $balance >= 0 ? 'text-[#227c70]' : 'text-red-600' }}">${{ number_format($balance, 2, ',', '.') }}</p></div>
                        </div>
                        <div class="mt-5 overflow-x-auto">
                            <table class="w-full min-w-[700px] text-left text-sm"><thead class="border-b bg-[#f8faf8] text-xs uppercase text-[#71807a]"><tr><th class="p-3">Fecha</th><th class="p-3">Tercero</th><th class="p-3">Comprobante</th><th class="p-3">Detalle</th><th class="p-3 text-right">Valor</th></tr></thead><tbody class="divide-y divide-[#e6ede8]">
                                @forelse ($movements as $line)
                                    <tr><td class="p-3">{{ $line->voucher?->voucher_date?->format('d/m/Y') }}</td><td class="p-3">{{ $line->voucher?->third_party ?: '—' }}</td><td class="p-3"><a href="{{ route('accounting.vouchers.accounting', $line->voucher) }}" class="font-bold text-[#227c70]">{{ $line->voucher?->consecutive }}</a></td><td class="p-3">{{ $line->detail }}</td><td class="p-3 text-right font-bold">${{ number_format((float) $line->debit - (float) $line->credit, 2, ',', '.') }}</td></tr>
                                @empty
                                    <tr><td colspan="5" class="p-8 text-center text-[#71807a]">No hay movimientos en las fechas seleccionadas.</td></tr>
                                @endforelse
                            </tbody></table>
                        </div>
                    @else
                        <div class="py-16 text-center"><p class="text-sm text-[#71807a]">Selecciona un banco o una caja para ver su detalle.</p></div>
                    @endif
                </section>
            </div>
        </div>
    </main>
</x-app-layout>
