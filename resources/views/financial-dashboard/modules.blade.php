<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-2xl font-black text-[#192522]">Indicadores y monedas</h2>
            <a href="{{ route('dashboard') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2 text-sm font-bold text-[#227c70]">Volver al tablero</a>
        </div>
    </x-slot>
    <main class="min-h-screen bg-[#f3f5f1] px-4 py-10 sm:px-8">
        <div class="mx-auto max-w-6xl">
            <h1 class="text-xl font-black text-[#192522]">Selecciona una opción</h1>
            <div class="mt-5 grid gap-5 md:grid-cols-2">
                <a href="{{ route('financial-dashboard.index') }}" class="group flex min-h-40 flex-col rounded-lg border border-[#d7dfd8] bg-white p-6 shadow-sm hover:border-[#227c70]">
                    <h2 class="text-lg font-black text-[#192522]">Indicadores financieros</h2>
                    <p class="mt-2 text-sm text-[#71807a]">Rentabilidad, cartera e inventario</p>
                    <span class="mt-auto pt-5 text-sm font-bold text-[#227c70]">Abrir indicadores &rarr;</span>
                </a>
                <a href="{{ route('currency.index') }}" class="group flex min-h-40 flex-col rounded-lg border border-[#eadbd4] bg-white p-6 shadow-sm hover:border-[#d96b4c]">
                    <h2 class="text-lg font-black text-[#192522]">TRM y monedas</h2>
                    <p class="mt-2 text-sm text-[#71807a]">Tasas de cambio y conversor</p>
                    <span class="mt-auto pt-5 text-sm font-bold text-[#b65338]">Abrir monedas &rarr;</span>
                </a>
            </div>
        </div>
    </main>
</x-app-layout>