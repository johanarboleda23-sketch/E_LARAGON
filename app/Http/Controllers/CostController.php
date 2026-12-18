<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\PurchaseDetail;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CostController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2200'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $year = (int) ($data['year'] ?? now()->year);
        $month = (int) ($data['month'] ?? now()->month);
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $dateRange = [$start->toDateString(), $start->endOfMonth()->toDateString()];
        $items = Item::query()
            ->where('type', 'producto')
            ->when($data['search'] ?? null, fn ($query, $term) => $query->where(function ($query) use ($term): void {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%');
            }))
            ->orderBy('name')
            ->get();
        $monthCosts = PurchaseDetail::query()
            ->where('purchase_line_type', 'producto')
            ->whereNotNull('item_id')
            ->whereHas('purchase', fn ($query) => $query
                ->whereDate('purchase_date', '>=', $dateRange[0])
                ->whereDate('purchase_date', '<=', $dateRange[1]))
            ->selectRaw('item_id, SUM(quantity) as purchased_quantity, SUM(quantity * cost_price) as purchase_cost')
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        $search = $data['search'] ?? '';

        return view('costs.index', compact('items', 'monthCosts', 'year', 'month', 'search'));
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*' => ['required', 'integer', 'distinct'],
        ], [
            'items.required' => 'Selecciona al menos un producto para eliminar.',
            'items.min' => 'Selecciona al menos un producto para eliminar.',
            'items.max' => 'Puedes eliminar hasta 1.000 productos a la vez.',
        ]);

        [$deletedCount, $protectedCount] = DB::transaction(function () use ($data): array {
            $items = Item::query()
                ->where('type', 'producto')
                ->whereKey($data['items'])
                ->lockForUpdate()
                ->get();

            if ($items->count() !== count($data['items'])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o más productos no pertenecen a la empresa activa.',
                ]);
            }

            $itemIds = $items->modelKeys();
            $itemIdsWithHistory = collect([
                DB::table('purchase_details')->whereIn('item_id', $itemIds)->distinct()->pluck('item_id'),
                DB::table('sale_details')->whereIn('item_id', $itemIds)->distinct()->pluck('item_id'),
                DB::table('commercial_document_lines')->whereIn('item_id', $itemIds)->distinct()->pluck('item_id'),
                DB::table('inventory_movements')->whereIn('item_id', $itemIds)->distinct()->pluck('item_id'),
            ])->flatten()->unique()->flip();
            $deletedCount = 0;
            $protectedCount = 0;

            foreach ($items as $item) {
                if ($itemIdsWithHistory->has($item->id)) {
                    $protectedCount++;

                    continue;
                }

                $item->delete();
                $deletedCount++;
            }

            return [$deletedCount, $protectedCount];
        });

        if ($protectedCount > 0) {
            return back()->with('warning', "Se eliminaron {$deletedCount} productos. Se conservaron {$protectedCount} porque tienen movimientos o documentos asociados.");
        }

        return back()->with('success', "Se eliminaron {$deletedCount} productos.");
    }

    /**
     * Actualiza el margen deseado de un producto y, si se solicita, aplica el precio de venta
     * sugerido (costo promedio * (1 + margen%)) como el nuevo precio de venta vigente.
     */
    public function update(Request $request, Item $item): RedirectResponse
    {
        abort_if($item->type !== 'producto', 422, 'Solo los productos manejan costo e inventario.');

        $data = $request->validate([
            'desired_margin_percentage' => ['required', 'numeric', 'min:0', 'max:1000'],
            'apply_to_sale_price' => ['nullable', 'boolean'],
        ]);

        $item->update(['desired_margin_percentage' => $data['desired_margin_percentage']]);

        $message = 'Margen deseado actualizado.';

        if ($request->boolean('apply_to_sale_price')) {
            $suggested = $item->suggestedSalePrice();
            if ($suggested === null) {
                return back()->with('success', $message.' No se pudo calcular el precio sugerido: el producto aún no tiene costo promedio (necesita al menos una compra).');
            }
            $item->update(['sale_price' => $suggested]);
            $message .= ' Precio de venta actualizado a $'.number_format($suggested, 2).'.';
        }

        return back()->with('success', $message);
    }
}
