<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#d96b4c]">Reportes / Retenciones</p>
                <h2 class="mt-1 text-2xl font-black text-[#192522]">Certificados de retención</h2>
            </div>
            <a href="{{ route('reports.index') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">Reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @if (session('success'))
                <div role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-lg border border-[#d7dfd8] bg-white p-5">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#d96b4c]">Retenciones practicadas</p>
                    <h1 class="mt-2 text-xl font-black text-[#192522]">Enviar resumen al tercero</h1>
                    <form method="POST" action="{{ route('reports.certificates.send') }}" class="mt-5 grid gap-3">
                        @csrf
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Tercero
                            <select name="third_party_id" class="rounded-lg border-[#cbd6cf] text-sm" required>
                                <option value="">Selecciona proveedor</option>
                                @foreach ($thirdParties->where('is_supplier', true) as $thirdParty)
                                    <option value="{{ $thirdParty->id }}" data-email="{{ $thirdParty->email }}" @selected((string) old('third_party_id') === (string) $thirdParty->id)>{{ $thirdParty->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Correo destinatario
                            <input type="email" name="email" value="{{ old('email') }}" class="rounded-lg border-[#cbd6cf] text-sm" required>
                        </label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-xs font-bold text-[#52635b]">Desde<input type="date" name="from" value="{{ old('from', now()->startOfYear()->toDateString()) }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                            <label class="grid gap-1 text-xs font-bold text-[#52635b]">Hasta<input type="date" name="to" value="{{ old('to', now()->toDateString()) }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                        </div>
                        <button class="mt-1 justify-self-start rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white">Enviar resumen</button>
                    </form>
                </section>

                <section class="rounded-lg border border-[#d7dfd8] bg-white p-5">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#d96b4c]">Retenciones sufridas</p>
                    <h2 class="mt-2 text-xl font-black text-[#192522]">Solicitar certificado</h2>
                    <form method="POST" action="{{ route('reports.certificates.request') }}" class="mt-5 grid gap-3">
                        @csrf
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Cliente o agente retenedor
                            <select name="third_party_id" class="rounded-lg border-[#cbd6cf] text-sm" required>
                                <option value="">Selecciona tercero</option>
                                @foreach ($thirdParties->where('is_customer', true) as $thirdParty)
                                    <option value="{{ $thirdParty->id }}" data-email="{{ $thirdParty->email }}" @selected((string) old('third_party_id') === (string) $thirdParty->id)>{{ $thirdParty->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs font-bold text-[#52635b]">Correo destinatario
                            <input type="email" name="email" value="{{ old('email') }}" class="rounded-lg border-[#cbd6cf] text-sm" required>
                        </label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-xs font-bold text-[#52635b]">Desde<input type="date" name="from" value="{{ old('from', now()->startOfYear()->toDateString()) }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                            <label class="grid gap-1 text-xs font-bold text-[#52635b]">Hasta<input type="date" name="to" value="{{ old('to', now()->toDateString()) }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                        </div>
                        <button class="mt-1 justify-self-start rounded-lg border border-[#227c70] px-4 py-2.5 text-sm font-bold text-[#227c70]">Enviar solicitud</button>
                    </form>
                </section>
            </div>
        </div>
    </main>
</x-app-layout>