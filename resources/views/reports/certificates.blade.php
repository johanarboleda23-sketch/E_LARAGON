<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div><p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">Reportes financieros</p><h2 class="mt-1 text-2xl font-black text-[#192522]">Certificados de retención</h2></div>
            <a href="{{ route('reports.index') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">← Reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-7xl">
            @if (session('success'))<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
            @if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif

            <section class="rounded-lg border border-[#d7dfd8] bg-white p-5">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div><p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#227c70]">Gestión tributaria</p><h1 class="mt-1 text-xl font-black text-[#192522]">Generar o enviar certificados</h1></div>
                    <form method="GET" action="{{ route('reports.certificates') }}" class="flex items-end gap-2">
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Año gravable<input type="number" name="retention_year" min="2000" max="2100" value="{{ $year }}" class="w-32 rounded-lg border-[#cbd6cf] text-sm"></label>
                        <button class="rounded-lg border border-[#227c70] px-4 py-2.5 text-xs font-bold text-[#227c70]">Consultar</button>
                    </form>
                </div>

                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <form method="POST" action="{{ route('retention-certificates.generate') }}" class="grid gap-3 rounded-lg border border-[#d7dfd8] p-4">
                        @csrf<input type="hidden" name="kind" value="customer"><input type="hidden" name="taxable_year" value="{{ $year }}">
                        <h2 class="text-sm font-black text-[#192522]">Certificados a clientes</h2>
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuentas PUC<select name="account_ids[]" multiple required class="h-28 rounded-lg border-[#cbd6cf] text-sm">@foreach ($retentionAccounts as $account)<option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name }}</option>@endforeach</select></label>
                        <button class="rounded-lg bg-[#227c70] px-4 py-2.5 text-xs font-bold text-white">Generar certificados</button>
                    </form>
                    <form method="POST" action="{{ route('retention-certificates.generate') }}" class="grid gap-3 rounded-lg border border-[#d7dfd8] p-4">
                        @csrf<input type="hidden" name="kind" value="supplier"><input type="hidden" name="taxable_year" value="{{ $year }}">
                        <h2 class="text-sm font-black text-[#192522]">Solicitudes a proveedores</h2>
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuentas PUC<select name="account_ids[]" multiple required class="h-28 rounded-lg border-[#cbd6cf] text-sm">@foreach ($retentionAccounts as $account)<option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name }}</option>@endforeach</select></label>
                        <button class="rounded-lg border border-[#227c70] px-4 py-2.5 text-xs font-bold text-[#227c70]">Generar solicitudes</button>
                    </form>
                </div>

                <div class="mt-5 overflow-x-auto rounded-lg border border-[#d7dfd8]">
                    <table class="w-full min-w-[900px] text-left text-xs"><thead class="bg-[#192522] text-white"><tr><th class="p-3">Tercero</th><th class="p-3">Tipo</th><th class="p-3">Correo</th><th class="p-3 text-right">Valor</th><th class="p-3">Estado</th><th class="p-3 text-right">Acciones</th></tr></thead><tbody class="divide-y divide-[#e6ede8]">
                        @forelse ($certificates as $certificate)
                            <tr><td class="p-3 font-bold">{{ $certificate->third_party_name }}{{ $certificate->third_party_document ? ' · '.$certificate->third_party_document : '' }}</td><td class="p-3">{{ $certificate->kind === 'customer' ? 'Certificado cliente' : 'Solicitud proveedor' }}</td><td class="p-3">{{ $certificate->recipient_email ?: 'Sin correo registrado' }}</td><td class="p-3 text-right font-bold text-[#227c70]">${{ number_format($certificate->total_amount, 2, ',', '.') }}</td><td class="p-3"><span class="rounded-full px-2 py-1 font-bold {{ $certificate->status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $certificate->status === 'sent' ? 'Enviado' : 'Borrador' }}</span></td><td class="p-3"><div class="flex justify-end gap-1"><a href="{{ route('retention-certificates.edit', $certificate) }}" class="rounded border px-2 py-1">Editar</a><a href="{{ route('retention-certificates.download', $certificate) }}" target="_blank" class="rounded border px-2 py-1 text-[#227c70]">Descargar</a>@if($certificate->recipient_email)<form method="POST" action="{{ route('retention-certificates.send', $certificate) }}">@csrf<button class="rounded bg-[#227c70] px-2 py-1 text-white">Enviar</button></form>@endif</div></td></tr>
                        @empty
                            <tr><td colspan="6" class="p-8 text-center text-[#71807a]">No hay certificados para {{ $year }}.</td></tr>
                        @endforelse
                    </tbody></table>
                </div>
            </section>
        </div>
    </main>
</x-app-layout>
