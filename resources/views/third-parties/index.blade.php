<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-xl font-bold text-gray-800">Registro de terceros</h2>
            <div class="flex gap-2">
                <a href="{{ route('third-parties.template') }}" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-gray-700">⬇ Descargar plantilla</a>
                <button type="button" onclick="document.getElementById('third-party-import-modal').classList.remove('hidden')" class="rounded-lg bg-[#227c70] px-3 py-2 text-xs font-bold text-white">⇧ Migrar terceros</button>
            </div>
        </div>
    </x-slot>

    <div id="third-party-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl">
            <div class="mb-3 flex items-start justify-between">
                <h3 class="text-lg font-bold text-gray-800">Migrar terceros desde Excel</h3>
                <button type="button" onclick="document.getElementById('third-party-import-modal').classList.add('hidden')" class="text-gray-400">✕</button>
            </div>
            <p class="mb-3 text-xs text-gray-500">Usa nuestra plantilla para indicar si cada tercero es cliente, proveedor y/o empleado, junto con su documento, correo y teléfono. Máximo 500 registros por archivo.</p>
            <form method="POST" action="{{ route('third-parties.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <input type="file" name="file" accept=".xlsx,.csv,.txt" required class="w-full rounded border-gray-300 text-sm">
                <button class="w-full rounded bg-[#227c70] px-3 py-2 text-sm font-bold text-white">Migrar terceros</button>
            </form>
        </div>
    </div>

    <div class="min-h-screen bg-gray-50 p-5">
        <div class="mx-auto grid max-w-7xl gap-5 lg:grid-cols-[340px_1fr]">
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h3 class="mb-4 font-bold">Nuevo tercero</h3>
                @if (session('success'))
                    <div class="mb-3 rounded bg-emerald-50 p-2 text-sm text-emerald-700">{{ session('success') }}</div>
                @endif
                @if ($errors->any())
                    <div class="mb-3 rounded bg-red-50 p-3 text-sm text-red-700" role="alert">
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div data-third-party-editor>
                    <form method="POST" action="{{ route('third-parties.store') }}" class="space-y-3">
                        @csrf
                        <input name="name" value="{{ old('name') }}" required placeholder="Nombre o razón social" class="w-full rounded border-gray-300 text-sm">
                        <input name="document" value="{{ old('document') }}" placeholder="Documento / NIT (sin DV)" class="w-full rounded border-gray-300 text-sm">
                        <input name="verification_digit" value="{{ old('verification_digit') }}" inputmode="numeric" maxlength="1" placeholder="DV (si aplica)" class="w-full rounded border-gray-300 text-sm" aria-label="Dígito de verificación">
                        <select name="type" class="w-full rounded border-gray-300 text-sm">
                            <option value="natural" @selected(old('type', 'natural') === 'natural')>Persona natural</option>
                            <option value="juridica" @selected(old('type') === 'juridica')>Persona jurídica</option>
                        </select>
                        <input name="email" type="email" value="{{ old('email') }}" placeholder="Correo" class="w-full rounded border-gray-300 text-sm">
                        <input name="phone" value="{{ old('phone') }}" placeholder="Teléfono" class="w-full rounded border-gray-300 text-sm">
                        <input name="address" value="{{ old('address') }}" placeholder="Dirección de domicilio" class="w-full rounded border-gray-300 text-sm">
                        <input name="city" value="{{ old('city') }}" placeholder="Ciudad" class="w-full rounded border-gray-300 text-sm">
                        <input name="neighborhood" value="{{ old('neighborhood') }}" placeholder="Barrio" class="w-full rounded border-gray-300 text-sm">
                        <div>
                            <label for="new-fiscal-responsibilities" class="mb-1 block text-xs font-semibold text-gray-700">Responsabilidades fiscales (RUT, casilla 53)</label>
                            <input id="new-fiscal-responsibilities" name="fiscal_responsibilities" value="{{ old('fiscal_responsibilities') }}" placeholder="Ej.: 05, 07, 48" class="w-full rounded border-gray-300 text-sm">
                            <p class="mt-1 text-xs text-gray-500">Escribe los códigos del RUT separados por coma; se pueden completar al leer el PDF.</p>
                        </div>
                        <div class="space-y-2 text-sm">
                            <label class="block"><input type="checkbox" name="is_customer" value="1" @checked(old('is_customer'))> CLIENTE</label>
                            <label class="block"><input type="checkbox" name="is_supplier" value="1" @checked(old('is_supplier'))> PROVEEDOR</label>
                            <label class="block"><input type="checkbox" name="is_employee" value="1" @checked(old('is_employee'))> EMPLEADO</label>
                        </div>
                        <button class="w-full rounded bg-pink-600 px-3 py-2 text-sm font-bold text-white">Guardar tercero</button>
                    </form>
                    <form data-rut-upload class="mt-4 space-y-2 rounded-lg border border-dashed border-gray-300 p-3">
                        @csrf
                        <label class="block text-xs font-semibold text-gray-700">Autocompletar desde PDF del RUT</label>
                        <input type="file" name="rut_pdf" accept="application/pdf,.pdf" required class="w-full text-xs">
                        <button type="button" data-rut-extract data-url="{{ route('third-parties.rut.extract') }}" class="w-full rounded border border-[#227c70] px-3 py-2 text-xs font-bold text-[#227c70]">Leer PDF y completar datos</button>
                    </form>
                    <p data-rut-feedback class="mt-2 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h3 class="mb-4 font-bold">Nuevo contrato de empleado</h3>
                <div class="mb-4 rounded-lg border border-[#d7dfd8] bg-[#f8faf8] p-3">
                    <label for="employee-document-lookup" class="mb-2 block text-xs font-bold text-[#52635b]">Buscar empleado por cédula registrada</label>
                    <div class="flex flex-wrap gap-2">
                        <input id="employee-document-lookup" inputmode="numeric" autocomplete="off" placeholder="Número de cédula" class="min-w-0 flex-1 rounded border-gray-300 text-sm">
                        <button id="employee-document-lookup-button" type="button" class="rounded bg-[#227c70] px-3 py-2 text-xs font-bold text-white" data-url="{{ route('third-parties.lookup-employee') }}">Buscar</button>
                    </div>
                    <p id="employee-document-feedback" class="mt-2 text-xs text-[#71807a]" aria-live="polite">Al encontrarla, se selecciona al empleado y se completan los datos de su contrato activo.</p>
                    <div id="employee-document-summary" class="mt-2 hidden rounded bg-white p-2 text-xs text-[#52635b]"></div>
                </div>
                <form id="employee-contract-form" method="POST" action="{{ route('employee-contracts.store') }}" class="grid gap-2 sm:grid-cols-2">
                    @csrf
                    <select id="contract-employee-select" name="third_party_id" required class="rounded border-gray-300 text-sm">
                        <option value="">Seleccione empleado</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" data-document="{{ $employee->document }}">{{ $employee->name }}{{ $employee->document ? ' · '.$employee->document : '' }}</option>
                        @endforeach
                    </select>
                    <select id="contract-type" name="contract_type" class="rounded border-gray-300 text-sm">
                        <option value="indefinido">Indefinido</option>
                        <option value="fijo">Término fijo</option>
                        <option value="obra_labor">Obra o labor</option>
                    </select>
                    <input name="start_date" type="date" required class="rounded border-gray-300 text-sm">
                    <input name="end_date" type="date" class="rounded border-gray-300 text-sm">
                    <input id="contract-salary" name="salary" type="number" min="0" step="0.01" required placeholder="Salario mensual" class="rounded border-gray-300 text-sm">
                    <select id="contract-eps" name="eps_name" class="rounded border-gray-300 text-sm">
                        <option value="">Selecciona la EPS</option>
                        @foreach (config('colombian_payroll_entities.eps') as $eps)
                            <option value="{{ $eps }}">{{ $eps }}</option>
                        @endforeach
                    </select>
                    <select id="contract-afp" name="afp_name" class="rounded border-gray-300 text-sm">
                        <option value="">Selecciona el fondo de pensión (AFP)</option>
                        @foreach (config('colombian_payroll_entities.afp') as $afp)
                            <option value="{{ $afp }}">{{ $afp }}</option>
                        @endforeach
                    </select>
                    <select id="contract-arl-name" name="arl_name" class="rounded border-gray-300 text-sm">
                        <option value="">Selecciona la ARL</option>
                        @foreach (config('colombian_payroll_entities.arl') as $arl)
                            <option value="{{ $arl }}">{{ $arl }}</option>
                        @endforeach
                    </select>
                    <select id="contract-arl-risk" name="arl_risk_class" required class="rounded border-gray-300 text-sm">
                        <option value="1">ARL Clase I</option>
                        <option value="2">ARL Clase II</option>
                        <option value="3">ARL Clase III</option>
                        <option value="4">ARL Clase IV</option>
                        <option value="5">ARL Clase V</option>
                    </select>
                    <select id="contract-compensation-fund" name="compensation_fund_name" class="rounded border-gray-300 text-sm">
                        <option value="">Selecciona la caja de compensación</option>
                        @foreach (config('colombian_payroll_entities.compensation_funds') as $fund)
                            <option value="{{ $fund }}">{{ $fund }}</option>
                        @endforeach
                    </select>
                    <button class="rounded bg-violet-600 px-3 py-2 text-sm font-bold text-white sm:col-span-2">Crear contrato</button>
                </form>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold">Terceros registrados</h3>
                    <div class="flex gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 text-xs font-bold">
                        <a href="{{ route('third-parties.index') }}" class="rounded px-3 py-1.5 {{ $showArchived ? 'text-gray-600' : 'bg-[#227c70] text-white' }}">Activos</a>
                        <a href="{{ route('third-parties.index', ['archived' => 1]) }}" class="rounded px-3 py-1.5 {{ $showArchived ? 'bg-[#227c70] text-white' : 'text-gray-600' }}">Archivados</a>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-gray-50 text-xs uppercase">
                            <tr>
                                <th class="p-2">Nombre</th>
                                <th class="p-2">Documento / NIT</th>
                                <th class="p-2">Responsabilidades RUT</th>
                                <th class="p-2">Perfiles</th>
                                <th class="p-2">Contrato</th>
                                <th class="p-2">Correo</th>
                                <th class="p-2">Domicilio</th>
                                <th class="p-2">Estado</th>
                                <th class="p-2">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($thirdParties as $thirdParty)
                                <tr class="border-b">
                                    <td class="p-2 font-semibold">{{ $thirdParty->name }}</td>
                                    <td class="p-2">
                                        {{ $thirdParty->document }}
                                        @if ($thirdParty->verification_digit !== null)
                                            - {{ $thirdParty->verification_digit }}
                                        @endif
                                    </td>
                                    <td class="p-2">{{ implode(', ', $thirdParty->fiscal_responsibilities ?? []) ?: '—' }}</td>
                                    <td class="p-2">
                                        @if ($thirdParty->is_customer)
                                            <span class="mr-1 rounded bg-blue-100 px-1 text-xs text-blue-700">CLIENTE</span>
                                        @endif
                                        @if ($thirdParty->is_supplier)
                                            <span class="mr-1 rounded bg-amber-100 px-1 text-xs text-amber-700">PROVEEDOR</span>
                                        @endif
                                        @if ($thirdParty->is_employee)
                                            <span class="rounded bg-violet-100 px-1 text-xs text-violet-700">EMPLEADO</span>
                                        @endif
                                    </td>
                                    <td class="p-2">
                                        @foreach ($thirdParty->contracts as $contract)
                                            <div class="mb-1 text-xs">
                                                {{ $contract->consecutive }}
                                                <form class="inline" method="POST" action="{{ route('employee-contracts.toggle-active', $contract) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="ml-1 text-violet-600">{{ $contract->active ? 'Desactivar' : 'Activar' }}</button>
                                                </form>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="p-2">{{ $thirdParty->email }}</td>
                                    <td class="p-2">
                                        <div>{{ $thirdParty->address }}</div>
                                        <div class="text-xs text-gray-500">{{ collect([$thirdParty->neighborhood, $thirdParty->city])->filter()->implode(', ') }}</div>
                                    </td>
                                    <td class="p-2">{{ $thirdParty->active ? 'Activo' : 'Inactivo' }}{{ $thirdParty->archived_at ? ' · Archivado' : '' }}</td>
                                    <td class="space-y-2 p-2">
                                        <a href="{{ route('third-parties.show', $thirdParty) }}" class="inline-block rounded bg-[#227c70] px-2 py-1 text-xs font-bold text-white">Ver ficha</a>
                                        <button type="button" onclick="document.getElementById('edit-third-party-{{ $thirdParty->id }}').showModal()" class="rounded bg-blue-600 px-2 py-1 text-xs font-bold text-white">Editar</button>
                                        <a href="{{ route('accounting.vouchers.index.typed', ['voucherType' => 'ajuste_contable', 'third_party_id' => $thirdParty->id]) }}" class="inline-block rounded bg-amber-600 px-2 py-1 text-xs font-bold text-white">Nota de ajuste</a>
                                        <form method="POST" action="{{ route('third-parties.toggle-active', $thirdParty) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="rounded px-2 py-1 text-xs font-bold text-white {{ $thirdParty->active ? 'bg-red-500' : 'bg-emerald-600' }}">{{ $thirdParty->active ? 'Desactivar' : 'Activar' }}</button>
                                        </form>
                                        @if ($thirdParty->archived_at)
                                            <form method="POST" action="{{ route('third-parties.unarchive', $thirdParty) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="rounded bg-gray-500 px-2 py-1 text-xs font-bold text-white">Restaurar</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('third-parties.archive', $thirdParty) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="rounded bg-gray-500 px-2 py-1 text-xs font-bold text-white">Archivar</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('third-parties.destroy', $thirdParty) }}" onsubmit="return confirm('¿Eliminar definitivamente este tercero?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="rounded bg-red-700 px-2 py-1 text-xs font-bold text-white">Eliminar</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="p-3">No hay terceros registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    @foreach ($thirdParties as $thirdParty)
        <dialog id="edit-third-party-{{ $thirdParty->id }}" class="w-full max-w-3xl rounded-xl p-0 shadow-xl backdrop:bg-black/50">
            <div class="max-h-[90vh] overflow-y-auto p-5">
                <div class="mb-4 flex items-center justify-between gap-4">
                    <h3 class="text-lg font-bold text-gray-800">Editar tercero</h3>
                    <button type="button" onclick="this.closest('dialog').close()" class="rounded border px-3 py-1 text-sm">Cerrar</button>
                </div>
                <div data-third-party-editor>
                    <form method="POST" action="{{ route('third-parties.update', $thirdParty) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <input name="name" value="{{ $thirdParty->name }}" required placeholder="Nombre o razón social" class="rounded border-gray-300 text-sm">
                        <input name="document" value="{{ $thirdParty->document }}" placeholder="Documento / NIT (sin DV)" class="rounded border-gray-300 text-sm">
                        <input name="verification_digit" value="{{ $thirdParty->verification_digit }}" inputmode="numeric" maxlength="1" placeholder="DV (si aplica)" class="rounded border-gray-300 text-sm" aria-label="Dígito de verificación">
                        <select name="type" class="rounded border-gray-300 text-sm">
                            <option value="natural" @selected($thirdParty->type === 'natural')>Persona natural</option>
                            <option value="juridica" @selected($thirdParty->type === 'juridica')>Persona jurídica</option>
                        </select>
                        <input name="email" type="email" value="{{ $thirdParty->email }}" placeholder="Correo" class="rounded border-gray-300 text-sm">
                        <input name="phone" value="{{ $thirdParty->phone }}" placeholder="Teléfono" class="rounded border-gray-300 text-sm">
                        <input name="address" value="{{ $thirdParty->address }}" placeholder="Dirección de domicilio" class="rounded border-gray-300 text-sm sm:col-span-2">
                        <input name="city" value="{{ $thirdParty->city }}" placeholder="Ciudad" class="rounded border-gray-300 text-sm">
                        <input name="neighborhood" value="{{ $thirdParty->neighborhood }}" placeholder="Barrio" class="rounded border-gray-300 text-sm">
                        <div class="sm:col-span-2">
                            <label for="fiscal-responsibilities-{{ $thirdParty->id }}" class="mb-1 block text-xs font-semibold text-gray-700">Responsabilidades fiscales (RUT, casilla 53)</label>
                            <input id="fiscal-responsibilities-{{ $thirdParty->id }}" name="fiscal_responsibilities" value="{{ implode(', ', $thirdParty->fiscal_responsibilities ?? []) }}" placeholder="Ej.: 05, 07, 48" class="w-full rounded border-gray-300 text-sm">
                            <p class="mt-1 text-xs text-gray-500">Códigos separados por coma; también puedes autocompletar desde el PDF del RUT.</p>
                        </div>
                        <div class="space-y-2 text-sm sm:col-span-2">
                            <label class="block"><input type="checkbox" name="is_customer" value="1" @checked($thirdParty->is_customer)> CLIENTE</label>
                            <label class="block"><input type="checkbox" name="is_supplier" value="1" @checked($thirdParty->is_supplier)> PROVEEDOR</label>
                            <label class="block"><input type="checkbox" name="is_employee" value="1" @checked($thirdParty->is_employee)> EMPLEADO</label>
                        </div>
                        <select name="active" class="rounded border-gray-300 text-sm">
                            <option value="1" @selected($thirdParty->active)>Activo</option>
                            <option value="0" @selected(! $thirdParty->active)>Inactivo</option>
                        </select>
                        <button class="rounded bg-blue-600 px-3 py-2 text-sm font-bold text-white">Guardar cambios</button>
                    </form>
                    <form data-rut-upload class="mt-4 space-y-2 rounded-lg border border-dashed border-gray-300 p-3">
                        @csrf
                        <label class="block text-xs font-semibold text-gray-700">Autocompletar desde PDF del RUT</label>
                        <input type="file" name="rut_pdf" accept="application/pdf,.pdf" required class="w-full text-xs">
                        <button type="button" data-rut-extract data-url="{{ route('third-parties.rut.extract') }}" class="w-full rounded border border-[#227c70] px-3 py-2 text-xs font-bold text-[#227c70]">Leer PDF y completar datos</button>
                    </form>
                    <p data-rut-feedback class="mt-2 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            </div>
        </dialog>
    @endforeach

    <script>
        const thirdPartyEditId = new URLSearchParams(window.location.search).get('edit');
        if (thirdPartyEditId) {
            document.getElementById(`edit-third-party-${thirdPartyEditId}`)?.showModal();
        }

        const calculateNitVerificationDigit = (value) => {
            const nit = String(value ?? '').trim();
            const weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

            if (!nit || !/^[\d\s.,]+$/.test(nit)) {
                return '';
            }

            const digits = nit.replace(/\D/g, '');
            if (!digits || digits.length > weights.length) {
                return '';
            }

            const sum = [...digits].reverse().reduce((total, digit, index) => {
                return total + Number(digit) * weights[index];
            }, 0);
            const remainder = sum % 11;

            return String(remainder < 2 ? remainder : 11 - remainder);
        };

        const thirdPartyForms = document.querySelectorAll('[data-third-party-editor] form[method="POST"]:not([data-rut-upload])');
        thirdPartyForms.forEach((dataForm) => {
            const documentInput = dataForm.querySelector('[name="document"]');
            const typeInput = dataForm.querySelector('[name="type"]');
            const verificationDigitInput = dataForm.querySelector('[name="verification_digit"]');
            const updateVerificationDigit = () => {
                const isLegalEntity = typeInput.value === 'juridica';
                verificationDigitInput.readOnly = isLegalEntity;
                if (isLegalEntity) {
                    verificationDigitInput.value = calculateNitVerificationDigit(documentInput.value);
                }
            };

            documentInput.addEventListener('input', updateVerificationDigit);
            typeInput.addEventListener('change', updateVerificationDigit);
            updateVerificationDigit();
        });

        const employeeLookupButton = document.getElementById('employee-document-lookup-button');
        employeeLookupButton?.addEventListener('click', async () => {
            const documentInput = document.getElementById('employee-document-lookup');
            const feedback = document.getElementById('employee-document-feedback');
            const summary = document.getElementById('employee-document-summary');
            const documentNumber = documentInput.value.trim();

            if (!documentNumber) {
                feedback.textContent = 'Escribe el número de cédula del empleado.';
                feedback.className = 'mt-2 text-xs font-semibold text-red-700';
                documentInput.focus();
                return;
            }

            employeeLookupButton.disabled = true;
            employeeLookupButton.textContent = 'Buscando…';
            feedback.textContent = 'Consultando empleados registrados…';
            feedback.className = 'mt-2 text-xs text-[#71807a]';
            summary.classList.add('hidden');

            try {
                const url = new URL(employeeLookupButton.dataset.url, window.location.origin);
                url.searchParams.set('document', documentNumber);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (!response.ok || !result.found) {
                    throw new Error(result.message || 'No encontramos un empleado registrado con esa cédula.');
                }

                const employee = result.employee;
                document.getElementById('contract-employee-select').value = employee.id;
                document.getElementById('contract-salary').value = employee.salary ?? '';
                document.getElementById('contract-type').value = employee.contract_type ?? 'indefinido';
                document.getElementById('contract-eps').value = employee.eps_name ?? '';
                document.getElementById('contract-afp').value = employee.afp_name ?? '';
                document.getElementById('contract-compensation-fund').value = employee.compensation_fund_name ?? '';
                document.getElementById('contract-arl-name').value = employee.arl_name ?? '';
                document.getElementById('contract-arl-risk').value = employee.arl_risk_class ?? '1';
                summary.textContent = `${employee.name} · C.C. ${employee.document || documentNumber}${employee.email ? ` · ${employee.email}` : ''}${employee.salary ? ` · Salario registrado: $${Number(employee.salary).toLocaleString('es-CO')}` : ''}`;
                summary.classList.remove('hidden');
                feedback.textContent = employee.salary ? 'Empleado encontrado. Completamos el contrato vigente; verifica salario, fechas y afiliaciones antes de guardar.' : 'Empleado encontrado. No tiene contrato activo; completa salario, fechas y afiliaciones antes de guardar.';
                feedback.className = 'mt-2 text-xs font-semibold text-emerald-700';
            } catch (error) {
                feedback.textContent = error instanceof Error ? error.message : 'No se pudo consultar el empleado.';
                feedback.className = 'mt-2 text-xs font-semibold text-red-700';
            } finally {
                employeeLookupButton.disabled = false;
                employeeLookupButton.textContent = 'Buscar';
            }
        });

        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-rut-extract]');

            if (!button) {
                return;
            }

            const editor = button.closest('[data-third-party-editor]');
            const uploadForm = editor.querySelector('[data-rut-upload]');
            const fileInput = uploadForm.querySelector('input[type="file"]');
            const feedback = editor.querySelector('[data-rut-feedback]');
            const file = fileInput.files[0];

            if (!file) {
                feedback.textContent = 'Selecciona el archivo PDF del RUT.';
                feedback.className = 'mt-2 text-xs text-red-700';
                return;
            }

            const formData = new FormData();
            formData.append('rut_pdf', file);
            formData.append('_token', uploadForm.querySelector('input[name="_token"]').value);
            button.disabled = true;
            button.textContent = 'Leyendo RUT…';
            feedback.textContent = '';

            try {
                const response = await fetch(button.dataset.url, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: formData,
                });
                const result = await response.json();

                if (!response.ok) {
                    const validationMessage = Object.values(result.errors || {}).flat()[0];
                    throw new Error(validationMessage || result.message || 'No se pudo leer el PDF.');
                }

                const dataForm = editor.querySelector('form[method="POST"]:not([data-rut-upload])');

                Object.entries(result.data).forEach(([name, value]) => {
                    const input = dataForm.querySelector(`[name="${name}"]`);

                    if (input && value !== null && value !== '') {
                        input.value = value;
                    }
                });

                dataForm.querySelector('[name="type"]')?.dispatchEvent(new Event('change'));
                feedback.textContent = 'Datos extraídos. Revísalos antes de guardar.';
                feedback.className = 'mt-2 text-xs text-emerald-700';
            } catch (error) {
                feedback.textContent = error instanceof Error ? error.message : 'Ocurrió un error al leer el PDF.';
                feedback.className = 'mt-2 text-xs text-red-700';
            } finally {
                button.disabled = false;
                button.textContent = 'Leer PDF y completar datos';
            }
        });
    </script>
</x-app-layout>
