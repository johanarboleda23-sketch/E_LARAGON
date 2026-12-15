<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#d96b4c]">Reportes / Tesorería</p>
                <h2 class="mt-1 text-2xl font-black text-[#192522]">Caja / Bancos</h2>
            </div>
            <a href="{{ route('reports.index') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">Reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            <section class="flex flex-wrap items-end justify-between gap-4 border-b border-[#d7dfd8] pb-5">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-[#71807a]">Saldos contables</p>
                    <h1 class="mt-1 text-2xl font-black text-[#192522]">Cuentas de caja y bancos</h1>
                </div>
                <p class="text-sm font-bold text-[#227c70]">Saldo neto: ${{ number_format((float) $accounts->sum('balance'), 2) }}</p>
            </section>

            <div class="mt-5 overflow-x-auto rounded-lg border border-[#d7dfd8] bg-white">
                <table class="w-full min-w-[620px] text-left text-sm">
                    <thead class="bg-[#192522] text-xs uppercase tracking-wider text-white">
                        <tr><th class="p-3">Código PUC</th><th class="p-3">Cuenta</th><th class="p-3 text-right">Débitos</th><th class="p-3 text-right">Créditos</th><th class="p-3 text-right">Saldo</th></tr>
                    </thead>
                    <tbody class="divide-y divide-[#e6ede8]">
                        @forelse ($accounts as $account)
                            <tr>
                                <td class="p-3 font-semibold">{{ $account->code }}</td>
                                <td class="p-3">{{ $account->name }}</td>
                                <td class="p-3 text-right">${{ number_format((float) $account->debit_total, 2) }}</td>
                                <td class="p-3 text-right">${{ number_format((float) $account->credit_total, 2) }}</td>
                                <td class="p-3 text-right font-bold">${{ number_format((float) $account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-[#71807a]">No hay cuentas de caja o bancos activas configuradas en el PUC.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</x-app-layout>