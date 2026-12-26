<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#d96b4c]">Contabilidad / {{ $voucherTypeLabel ?? 'Comprobantes' }}</p>
                <h2 class="mt-1 text-xl font-black text-[#192522]">{{ $voucherTypeLabel ?? 'Comprobantes contables' }}</h2>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('accounting.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70] hover:bg-[#f3f5f1]">Contabilidad</a>
                <a href="{{ route('accounting.puc.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70] hover:bg-[#f3f5f1]">PUC</a>
                <a href="{{ route('reports.index', ['type' => 'all']) }}" class="rounded-xl border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70] hover:bg-[#f3f5f1]">Todos los comprobantes</a>
                <a href="{{ route('currency.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70] hover:bg-[#f3f5f1]">TRM / Monedas</a>
                @if($voucherType === 'saldos_iniciales')
                    <a href="{{ route('accounting.opening-balances.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-3 py-2 text-xs font-bold text-[#227c70] hover:bg-[#f3f5f1]">Cartera importada</a>
                    <button type="button" onclick="document.getElementById('opening-balance-import-modal').classList.remove('hidden')" class="rounded-xl bg-[#227c70] px-3 py-2 text-xs font-bold text-white hover:bg-[#1a5f55]">Importar Excel</button>
                @endif
                @if(!$voucherType && !$commercialDocument)
                    <button type="button" onclick="document.getElementById('voucher-import-modal').classList.remove('hidden')" class="rounded-xl bg-[#227c70] px-3 py-2 text-xs font-bold text-white hover:bg-[#1a5f55]">Importar servicios</button>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto grid max-w-7xl gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            @if($selectedVoucher)
                <div class="lg:col-span-2">
                    <x-document-preview
                        title="Comprobante contable"
                        :number="$selectedVoucher->consecutive"
                        :date="$selectedVoucher->voucher_date?->format('d/m/Y')"
                        party-label="Tercero"
                        :party="$selectedVoucher->third_party"
                        :fields="[
                            ['label' => 'Tipo', 'value' => strtoupper(str_replace('_', ' ', $selectedVoucher->voucher_type))],
                            ['label' => 'Descripción', 'value' => $selectedVoucher->description],
                            ['label' => 'Creado por', 'value' => $selectedVoucher->creator?->name],
                        ]"
                        :columns="[
                            ['key' => 'account.code', 'label' => 'Cuenta'],
                            ['key' => 'account.name', 'label' => 'Nombre'],
                            ['key' => 'detail', 'label' => 'Detalle'],
                            ['key' => 'debit', 'label' => 'Débito'],
                            ['key' => 'credit', 'label' => 'Crédito'],
                        ]"
                        :rows="$selectedVoucher->lines"
                        :totals="[['label' => 'Total débito / crédito', 'value' => '$'.number_format((float) $selectedVoucher->total_debit, 2)]]"
                        :actions="[['label' => 'Ver contabilización', 'url' => route('accounting.vouchers.accounting', $selectedVoucher)]]"
                    />
                </div>
            @endif
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h1 class="mb-5 text-lg font-bold text-gray-800">{{ $voucherTypeLabel ? 'Nuevo '.$voucherTypeLabel : 'Nuevo comprobante' }}</h1>
                @if(session('success')) <div class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-700">{{ session('success') }}</div> @endif
                @if($errors->any()) <div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div> @endif
                @if($commercialDocument)
                    <div class="mb-4 rounded-md border border-teal-200 bg-teal-50 p-3 text-sm text-teal-900">
                        <strong>Contabilización manual de {{ $commercialDocument->consecutive }}</strong>
                        <span class="block">Tercero: {{ $commercialDocument->third_party_name }} · Total de la nota: ${{ number_format($commercialDocument->total, 2) }}</span>
                        <span class="block text-xs">Selecciona las cuentas PUC. El sistema exige que débito y crédito coincidan con el total.</span>
                    </div>
                @endif

                <form method="POST" action="{{ $voucherType ? route('accounting.vouchers.store.typed', ['voucherType' => $voucherType]) : route('accounting.vouchers.store') }}" id="voucher-form" data-open-balances-url="{{ route('accounting.vouchers.open-balances') }}">
                    @csrf
                    @if($commercialDocument)<input type="hidden" name="commercial_document_id" value="{{ $commercialDocument->id }}">@endif
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">Tipo de comprobante</label>
                            @if($voucherType)
                                <input type="hidden" name="voucher_type" value="{{ $voucherType }}">
                                <div class="flex min-h-10 items-center rounded-md border border-[#d7dfd8] bg-[#f3f5f1] px-3 text-sm font-bold text-[#192522]">{{ $voucherTypeLabel }}</div>
                            @else
                            <select name="voucher_type" required class="w-full rounded-md border-gray-300 text-sm">
                                <option value="egreso" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'egreso')>Egreso / Gasto</option>
                                <option value="recibo_caja" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'recibo_caja')>Recibo de caja</option>
                                <option value="ajuste_contable" @selected(old('voucher_type', request('type')) === 'ajuste_contable')>Ajuste contable</option>
                                <option value="nomina" @selected(old('voucher_type', request('type')) === 'nomina')>Nómina</option>
                                <option value="seguridad_social" @selected(old('voucher_type', request('type')) === 'seguridad_social')>Pago de seguridad social</option>
                                <option value="provision_empleados" @selected(old('voucher_type', request('type')) === 'provision_empleados')>Provisión de empleados</option>
                                <option value="nota_credito_cliente" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'nota_credito_cliente')>Nota crédito cliente</option>
                                <option value="nota_credito_proveedor" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'nota_credito_proveedor')>Nota crédito proveedor</option>
                                <option value="nota_debito_cliente" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'nota_debito_cliente')>Nota débito cliente</option>
                                <option value="nota_debito_proveedor" @selected(old('voucher_type', $voucherPrefill['voucher_type'] ?? request('type')) === 'nota_debito_proveedor')>Nota débito proveedor</option>
                            </select>
                            @endif
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">Fecha de elaboración</label>
                            <input type="date" name="voucher_date" value="{{ old('voucher_date', $voucherPrefill['voucher_date'] ?? now()->toDateString()) }}" required class="w-full rounded-md border-gray-300 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">Consecutivo</label>
                            <input type="text" name="consecutive" value="{{ old('consecutive', $voucherPrefill['consecutive'] ?? $nextConsecutive ?? 'COM-'.now()->format('YmdHis')) }}" required class="w-full rounded-md border-gray-300 text-sm">
                        </div>
                    </div>
                    <input type="hidden" name="third_party" id="third-party-select" value="{{ old('third_party', $voucherPrefill['third_party'] ?? '') }}">
                    @php
                        $thirdPartyOptions = collect()
                            ->merge($customers->map(fn ($party) => ['name' => $party->name, 'profile' => 'customer', 'label' => $party->name]))
                            ->merge($suppliers->map(fn ($party) => ['name' => $party->name, 'profile' => 'supplier', 'label' => $party->name]))
                            ->merge($employees->map(fn ($party) => ['name' => $party->name, 'profile' => 'employee', 'label' => $party->name.($party->document ? ' · '.$party->document : '')]))
                            ->values();
                    @endphp

                    <div class="mt-6 overflow-x-auto">
                        <datalist id="chart-account-options">
                            @foreach($accounts as $account)
                                <option value="{{ $account->code }} - {{ $account->name }}"></option>
                            @endforeach
                        </datalist>
                        <datalist id="third-party-options"></datalist>
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-100 text-xs font-bold text-gray-700">
                                <tr><th class="p-2">#</th><th class="p-2">Cuenta contable</th><th class="p-2">Tercero</th><th class="p-2">Detalle contable</th><th class="p-2">Descripción</th><th class="p-2">Débito</th><th class="p-2">Crédito</th><th></th></tr>
                            </thead>
                            <tbody id="voucher-lines"></tbody>
                        </table>
                    </div>
                    <button type="button" onclick="addLine()" class="mt-3 rounded-md bg-gray-100 px-3 py-2 text-xs font-semibold text-gray-700">+ Agregar cuenta</button>
                    <dl class="ml-auto mt-4 grid max-w-md grid-cols-[1fr_7rem_7rem] gap-x-3 gap-y-1 text-right text-sm">
                        <dt class="font-bold text-gray-700">Total :</dt>
                        <dd class="font-bold" id="total-debit">0.00</dd>
                        <dd class="font-bold" id="total-credit">0.00</dd>
                        <dt class="font-bold text-[#227c70]">Diferencia :</dt>
                        <dd></dd>
                        <dd class="font-bold text-[#227c70]" id="total-difference">0.00</dd>
                    </dl>
                    <div class="mt-4">
                        <label class="mb-1 block text-sm font-semibold text-[#227c70]" for="voucher-observations">Observaciones</label>
                        <textarea id="voucher-observations" name="description" rows="3" placeholder="Aquí podrás ingresar datos y/o comentarios adicionales del comprobante contable" class="w-full rounded-md border-gray-300 text-sm">{{ old('description', $voucherPrefill['description'] ?? '') }}</textarea>
                    </div>
                    <div class="mt-5 flex items-center justify-center gap-2 border-t pt-4">
                        <a href="{{ route('accounting.index') }}" class="rounded-md bg-sky-500 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600">Cancelar</a>
                        <button class="rounded-md bg-lime-600 px-4 py-2 text-sm font-semibold text-white hover:bg-lime-700">Guardar</button>
                    </div>
                </form>
            </section>

            <aside class="rounded-xl bg-white p-5 shadow-sm">
                <h2 class="mb-4 font-bold text-gray-800">Historial de {{ $voucherTypeLabel ?? 'comprobantes' }}</h2>
                <div class="space-y-3">
                    @forelse($vouchers as $voucher)
                        <article class="rounded-md border border-gray-100 p-3">
                            <div class="flex justify-between text-xs"><strong>{{ strtoupper(str_replace('_', ' ', $voucher->voucher_type)) }}</strong><span>{{ $voucher->consecutive }}</span></div>
                            <p class="mt-1 text-xs text-gray-500">{{ $voucher->voucher_date }} · {{ $voucher->creator?->name ?? 'Sistema' }}</p>
                            <p class="mt-2 text-sm font-semibold text-[#227c70]">${{ number_format($voucher->total_debit, 2) }}</p>
                            <div class="mt-2 flex flex-wrap gap-1 text-xs">
                                @if($voucherType)
                                    <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => $voucher->voucher_type, 'preview' => $voucher->id]) }}" class="rounded border px-2 py-1">Vista previa</a>
                                @else
                                    <a href="{{ route('accounting.vouchers.index', ['preview' => $voucher->id]) }}" class="rounded border px-2 py-1">Vista previa</a>
                                @endif
                                <a href="{{ route('accounting.vouchers.statement', $voucher) }}" class="rounded border px-2 py-1">Imprimir</a>
                                <button type="button" onclick="openVoucherModal({{ $voucher->id }})" class="rounded border px-2 py-1">Asiento contable</button>
                                <a href="{{ route('accounting.vouchers.statement', $voucher) }}?download=1" class="rounded border px-2 py-1">Descargar</a>
                                <a href="{{ route('accounting.vouchers.statement', $voucher) }}" class="rounded border px-2 py-1">Estado de cuenta</a>
                                @if(in_array($voucher->voucher_type, ['egreso', 'recibo_caja'], true))
                                    <form method="POST" action="{{ route('accounting.vouchers.email', $voucher) }}" class="flex gap-1">@csrf<input type="email" name="email" required placeholder="correo" class="w-32 rounded border px-1 py-1"><button class="rounded bg-[#227c70] px-2 py-1 text-white hover:bg-[#1a5f55]">Enviar</button></form>
                                @endif
                                <form method="POST" action="{{ route('accounting.vouchers.destroy', $voucher) }}" onsubmit="return confirm('¿Eliminar comprobante?')">@csrf @method('DELETE')<button class="rounded border border-red-200 px-2 py-1 text-red-600">Eliminar</button></form>
                            </div>
                        </article>
                    @empty
                        <p class="text-sm text-gray-500">No hay comprobantes registrados.</p>
                    @endforelse
                </div>
            </aside>
        </div>
    </div>
    @if($voucherType === 'saldos_iniciales')
        <div id="opening-balance-import-modal" class="fixed inset-0 z-50 hidden flex items-center justify-center overflow-y-auto bg-black/50 p-4" onclick="if(event.target===this) this.classList.add('hidden')">
            <section class="w-full max-w-2xl space-y-4 rounded-2xl bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#227c70]">Importación masiva</p>
                        <h3 class="mt-1 text-lg font-black text-[#192522]">Saldos iniciales</h3>
                    </div>
                    <button type="button" onclick="document.getElementById('opening-balance-import-modal').classList.add('hidden')" class="text-xl text-gray-400" aria-label="Cerrar">×</button>
                </div>
                <p class="text-sm leading-6 text-gray-600">
                    Cada fila crea un movimiento contable. Para cartera, agrega los datos de tercero y factura; el valor de débito/crédito será el saldo pendiente.
                    Los XML opcionales se usan para leer CUFE y completar fechas. <strong>No se vuelven a crear compras o ventas ni se mueve inventario.</strong>
                </p>
                <a href="{{ route('accounting.opening-balances.template') }}" class="inline-flex rounded-lg border border-[#d7dfd8] px-3 py-2 text-xs font-bold text-[#227c70]">Descargar plantilla CSV para Excel</a>
                <form method="POST" action="{{ route('accounting.opening-balances.import') }}" enctype="multipart/form-data" class="grid gap-3">
                    @csrf
                    <label class="grid gap-1 text-xs font-semibold text-gray-600">Fecha del comprobante
                        <input type="date" name="voucher_date" value="{{ old('voucher_date', now()->toDateString()) }}" required class="rounded-lg border-gray-300 text-sm">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-gray-600">Archivo Excel o CSV (máximo 500 filas)
                        <input type="file" name="file" accept=".xlsx,.csv,.txt" required class="rounded-lg border-gray-300 text-sm">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-gray-600">XML DIAN de facturas (opcional, puede seleccionar varios)
                        <input type="file" name="xml_files[]" accept=".xml,text/xml,application/xml" multiple class="rounded-lg border-gray-300 text-sm">
                    </label>
                    <p class="text-xs leading-5 text-gray-500">Las filas de clientes se registran al débito y las de proveedores al crédito. Las demás filas deben cuadrar el comprobante. Los terceros deben existir en el módulo de terceros.</p>
                    <button type="submit" class="rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#1a5f55]">Importar saldos y crear comprobante</button>
                </form>
            </section>
        </div>
    @endif
    <script>
        const accountOptions = <?php echo json_encode($accounts->map(fn ($account) => ['id' => $account->id, 'code' => $account->code, 'nature' => $account->nature, 'label' => $account->code . ' - ' . $account->name])->values()); ?>;
        const taxOptions = @json($taxOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        @php
            $initialLines = $commercialDocument
                ? [
                    ['third_party' => $commercialDocument->third_party_name, 'debit' => old('lines.0.debit', $commercialDocument->total), 'credit' => old('lines.0.credit')],
                    ['detail' => 'Contrapartida '.$commercialDocument->consecutive, 'debit' => old('lines.1.debit'), 'credit' => old('lines.1.credit', $commercialDocument->total)],
                ]
                : [['third_party' => old('third_party', $voucherPrefill['third_party'] ?? ''), 'debit' => old('lines.0.debit'), 'credit' => old('lines.0.credit')]];
        @endphp
        const initialLines = @json($initialLines);
        const thirdParties = @json($thirdPartyOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        let lineIndex = 0;
        const voucherForm = document.getElementById('voucher-form');
        const thirdPartySelect = document.getElementById('third-party-select');
        const voucherTypeInput = document.querySelector('[name="voucher_type"]');
        const taxKinds = ['retefuente', 'reteiva', 'ica'];

        function accountKind(code) {
            if (/^(2365|135515)/.test(code)) return 'retefuente';
            if (/^(2367|135517)/.test(code)) return 'reteiva';
            if (/^(2368|135518|2412|5115)/.test(code)) return 'ica';
            return /^(1305|2205|2335|2505)/.test(code) ? 'open' : 'ledger';
        }

        function taxChoices(code) {
            if (/^2365/.test(code)) return taxOptions.retefuente_purchase;
            if (/^135515/.test(code)) return taxOptions.retefuente_sale;
            if (/^(2367|135517)/.test(code)) return taxOptions.reteiva;
            return taxOptions.ica;
        }

        function lineHtml(i) {
            return `<td class="line-number p-2 text-xs font-bold text-gray-500"></td>
                <td class="p-2"><input type="text" list="chart-account-options" aria-label="Cuenta contable, escribe código o nombre" placeholder="Buscar cuenta" required class="account-search w-56 rounded border-gray-300 text-xs"><input type="hidden" name="lines[${i}][chart_of_account_id]" class="account-id"></td>
                <td class="p-2"><input type="text" list="third-party-options" aria-label="Tercero de la línea" placeholder="Buscar tercero" class="third-search w-48 rounded border-gray-300 text-xs"></td>
                <td class="p-2"><div class="grid w-72 gap-1"><select disabled class="detail-select w-full rounded border-gray-300 bg-gray-100 text-xs" aria-label="Detalle contable"></select><div class="tax-box hidden grid-cols-2 gap-1"><input type="number" step="0.01" min="0" placeholder="Base" aria-label="Base de la retención" class="tax-base rounded border-gray-300 text-xs"><input type="number" step="0.0001" min="0" placeholder="%" aria-label="Porcentaje" class="tax-pct rounded border-gray-300 text-xs"></div><input type="hidden" name="lines[${i}][source_type]" class="source-type"><input type="hidden" name="lines[${i}][source_id]" class="source-id"><p class="balance-message text-[10px] text-gray-500" aria-live="polite"></p></div></td>
                <td class="p-2"><input name="lines[${i}][detail]" placeholder="Descripción" class="line-detail w-48 rounded border-gray-300 text-xs"></td>
                <td class="p-2"><input type="number" step="0.01" min="0" name="lines[${i}][debit]" placeholder="0.00" class="debit w-28 rounded border-gray-300 text-right text-xs"></td>
                <td class="p-2"><input type="number" step="0.01" min="0" name="lines[${i}][credit]" placeholder="0.00" class="credit w-28 rounded border-gray-300 text-right text-xs"></td>
                <td class="p-2"><button type="button" onclick="removeLine(this)" class="text-red-500" aria-label="Quitar línea">×</button></td>`;
        }

        function addLine(preset = {}) {
            const row = document.createElement('tr');
            row.className = 'voucher-line border-b';
            row.innerHTML = lineHtml(lineIndex++);
            document.getElementById('voucher-lines').appendChild(row);
            row.querySelector('.third-search').value = preset.third_party ?? '';
            row.querySelector('.line-detail').value = preset.detail ?? '';
            row.querySelector('.debit').value = preset.debit ?? '';
            row.querySelector('.credit').value = preset.credit ?? '';
            renumberLines();
            updateTotals();
        }

        function renumberLines() {
            document.querySelectorAll('.voucher-line .line-number').forEach((cell, position) => { cell.textContent = position + 1; });
        }

        function rowThirdParty(row) {
            return row.querySelector('.third-search')?.value.trim() || thirdPartySelect.value;
        }

        function syncHeaderThirdParty() {
            const first = [...document.querySelectorAll('.third-search')].map((input) => input.value.trim()).find((value) => value);
            thirdPartySelect.value = first ?? '';
        }

        function resetDetail(row) {
            const select = row.querySelector('.detail-select');
            select.replaceChildren();
            select.disabled = true;
            select.classList.add('bg-gray-100');
            row.querySelector('.tax-box').classList.replace('grid', 'hidden');
            row.querySelector('.balance-message').textContent = '';
            row.querySelector('.source-type').value = '';
            row.querySelector('.source-id').value = '';
            delete row.dataset.kind;
        }

        function syncAccountSelection(input) {
            const row = input.closest('.voucher-line');
            const account = accountOptions.find((option) => option.label === input.value);
            row.querySelector('.account-id').value = account?.id ?? '';
            input.setCustomValidity(input.value && !account ? 'Selecciona una cuenta de la lista del PUC.' : '');
            resetDetail(row);
            if (!account) return;
            row.dataset.kind = accountKind(account.code);
            if (taxKinds.includes(row.dataset.kind)) {
                showTaxRates(row, account);
            } else {
                loadOpenBalances(row);
            }
        }

        function syncThirdSelection(input) {
            const known = thirdParties.find((party) => party.label === input.value);
            if (known) input.value = known.name;
            const valid = !input.value || thirdParties.some((party) => party.name === input.value);
            input.setCustomValidity(valid ? '' : 'Selecciona un tercero de la lista.');
            syncHeaderThirdParty();
            const row = input.closest('.voucher-line');
            if (['open', 'ledger'].includes(row.dataset.kind)) loadOpenBalances(row);
        }

        function showTaxRates(row, account) {
            const select = row.querySelector('.detail-select');
            const choices = taxChoices(account.code);
            select.add(new Option('Selecciona el porcentaje', ''));
            choices.forEach((choice) => select.add(new Option(`${choice.label} · ${choice.rate}%`, choice.rate)));
            select.add(new Option('Otro porcentaje (escríbelo)', ''));
            select.disabled = false; select.classList.remove('bg-gray-100');
            row.querySelector('.tax-box').classList.replace('hidden', 'grid');
            row.querySelector('.balance-message').textContent = row.dataset.kind === 'ica' && choices.length === 0
                ? 'Configura la tarifa de ICA de tu municipio en Administración o escribe el porcentaje.'
                : 'Elige el porcentaje, indica la base y el valor se calcula solo.';
        }

        function applyTax(row, fromSelect = false) {
            const select = row.querySelector('.detail-select');
            const baseInput = row.querySelector('.tax-base');
            const pctInput = row.querySelector('.tax-pct');
            if (fromSelect && select.value !== '') pctInput.value = select.value;
            if (fromSelect && !baseInput.value) {
                const others = [...document.querySelectorAll('.voucher-line')].filter((other) => other !== row)
                    .flatMap((other) => [Number(other.querySelector('.debit').value || 0), Number(other.querySelector('.credit').value || 0)]);
                const guess = Math.max(0, ...others);
                if (guess > 0) baseInput.value = guess.toFixed(2);
            }
            const amount = Math.round(Number(baseInput.value || 0) * Number(pctInput.value || 0)) / 100;
            if (amount <= 0) return;
            const account = accountOptions.find((option) => String(option.id) === row.querySelector('.account-id').value);
            const isCredit = ['credit', 'credito'].includes(account?.nature);
            row.querySelector('.debit').value = isCredit ? '' : amount.toFixed(2);
            row.querySelector('.credit').value = isCredit ? amount.toFixed(2) : '';
            row.querySelector('.line-detail').value = `Retención ${pctInput.value}% sobre $${fmt(baseInput.value)}`;
            updateTotals();
        }

        async function loadOpenBalances(row) {
            const accountId = row.querySelector('.account-id')?.value;
            const thirdParty = rowThirdParty(row);
            const select = row.querySelector('.detail-select');
            const message = row.querySelector('.balance-message');
            if (!select || !accountId) return;

            select.replaceChildren(new Option('Selecciona la factura o saldo abierto', ''));
            select.disabled = true;
            message.textContent = '';
            if (row.dataset.kind !== 'open' && !thirdParty) return;

            message.textContent = 'Consultando saldos…';
            try {
                const url = new URL(voucherForm.dataset.openBalancesUrl, window.location.origin);
                url.searchParams.set('chart_of_account_id', accountId);
                if (thirdParty) url.searchParams.set('third_party', thirdParty);
                url.searchParams.set('voucher_type', voucherTypeInput.value);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'No se pudieron consultar los saldos.');

                if (result.data.length === 0) {
                    message.textContent = 'No hay saldos abiertos para esta cuenta.';
                    return;
                }

                result.data.forEach((balance) => {
                    const option = new Option(balance.label, balance.source ? `${balance.source}:${balance.source_id ?? ''}` : 'ledger');
                    option.dataset.detail = balance.detail;
                    option.dataset.amount = balance.amount;
                    option.dataset.side = balance.side;
                    option.dataset.thirdParty = balance.third_party ?? '';
                    option.dataset.sourceType = balance.source === 'ledger' ? '' : (balance.source ?? '');
                    option.dataset.sourceId = balance.source_id ?? '';
                    select.add(option);
                });
                select.disabled = false; select.classList.remove('bg-gray-100');
                message.textContent = `${result.data.length} abierto(s). Selecciona uno para completar la descripción y el valor.`;
            } catch (error) {
                message.textContent = error instanceof Error ? error.message : 'Error al consultar saldos.';
            }
        }

        function applyOpenBalance(select) {
            const option = select.selectedOptions[0];
            const row = select.closest('.voucher-line');
            row.querySelector('.source-type').value = option?.dataset.sourceType ?? '';
            row.querySelector('.source-id').value = option?.dataset.sourceId ?? '';
            if (!option?.dataset.amount) return;
            row.querySelector('.line-detail').value = option.dataset.detail;
            const side = option.dataset.side;
            row.querySelector('.debit').value = side === 'debit' ? Number(option.dataset.amount).toFixed(2) : '0';
            row.querySelector('.credit').value = side === 'credit' ? Number(option.dataset.amount).toFixed(2) : '0';
            const rowThird = row.querySelector('.third-search');
            if (option.dataset.thirdParty && !rowThird.value) {
                rowThird.value = option.dataset.thirdParty;
                syncHeaderThirdParty();
            }
            updateTotals();
        }

        document.addEventListener('input', (event) => {
            if (event.target.matches('.account-search')) syncAccountSelection(event.target);
            if (event.target.matches('.third-search')) syncThirdSelection(event.target);
            if (event.target.matches('.tax-base, .tax-pct')) applyTax(event.target.closest('.voucher-line'));
        });
        document.addEventListener('change', (event) => {
            if (event.target.matches('.account-search')) syncAccountSelection(event.target);
            if (event.target.matches('.detail-select')) {
                const row = event.target.closest('.voucher-line');
                if (taxKinds.includes(row.dataset.kind)) applyTax(row, true);
                else applyOpenBalance(event.target);
            }
            if (event.target.matches('[name="voucher_type"]')) {
                if (event.target.matches('[name="voucher_type"]')) filterThirdParties(event.target.value);
                document.querySelectorAll('.voucher-line').forEach((row) => {
                    if (['open', 'ledger'].includes(row.dataset.kind)) loadOpenBalances(row);
                });
            }
        });
        function removeLine(button) { if (document.querySelectorAll('.voucher-line').length > 1) button.closest('tr').remove(); renumberLines(); syncHeaderThirdParty(); updateTotals(); }
        function fmt(n) { return (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        function updateTotals() {
            const sum = (selector) => [...document.querySelectorAll(selector)].reduce((total, input) => total + Number(input.value || 0), 0);
            const debit = sum('.debit');
            const credit = sum('.credit');
            document.getElementById('total-debit').textContent = fmt(debit);
            document.getElementById('total-credit').textContent = fmt(credit);
            document.getElementById('total-difference').textContent = fmt(debit - credit);
        }
        document.addEventListener('input', updateTotals);
        function filterThirdParties(voucherType) {
            const supplierTypes = ['egreso', 'seguridad_social', 'nota_debito_proveedor', 'nota_credito_proveedor'];
            const customerTypes = ['recibo_caja', 'nota_credito_cliente', 'nota_debito_cliente'];
            const employeeTypes = ['nomina', 'provision_empleados'];
            const profile = supplierTypes.includes(voucherType) ? 'supplier' : (customerTypes.includes(voucherType) ? 'customer' : (employeeTypes.includes(voucherType) ? 'employee' : null));
            const list = document.getElementById('third-party-options');
            list.replaceChildren();
            thirdParties.filter((party) => profile === null || party.profile === profile).forEach((party) => list.append(new Option('', party.label)));
        }
        filterThirdParties(voucherTypeInput.value);
        initialLines.forEach((line) => addLine(line));
        updateTotals();
    </script>
    <x-voucher-modal />

    <div id="voucher-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="w-full max-w-lg rounded-xl bg-white p-5 shadow-xl">
            <div class="mb-3 flex items-start justify-between">
                <h3 class="text-lg font-bold text-gray-800">Migrar causación de servicios</h3>
                <button type="button" onclick="document.getElementById('voucher-import-modal').classList.add('hidden')" class="text-gray-400">✕</button>
            </div>
            <p class="mb-3 text-xs text-gray-500">Sube hasta 500 servicios a la vez con nuestra plantilla: por cada fila se genera un comprobante con partida doble perfecta (gasto + IVA descontable como débito, cuenta por pagar e impuestos a cargo como crédito).</p>
            <a href="{{ route('accounting.vouchers.import-template') }}" class="mb-3 inline-block rounded-md border border-gray-200 px-3 py-2 text-xs font-bold text-gray-700">⬇ Descargar plantilla</a>
            <form method="POST" action="{{ route('accounting.vouchers.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <input type="file" name="file" accept=".xlsx,.csv,.txt" required class="w-full rounded border-gray-300 text-sm">
                <button class="w-full rounded bg-amber-600 px-3 py-2 text-sm font-bold text-white">Migrar servicios</button>
            </form>
        </div>
    </div>
</x-app-layout>
