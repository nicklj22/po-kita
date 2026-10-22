<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class BatchExportController extends Controller
{
    /**
     * The order list follows the filters on the orders page, so a filtered list exports as shown.
     */
    public function __invoke(Request $request, Batch $batch, string $report, string $format): Response
    {
        $fileName = $batch->slug.'-'.$report.'-'.now()->format('Y-m-d').'.'.$format;

        if ($report === 'recap') {
            $recap = $batch->recap();

            return $format === 'pdf'
                ? Pdf::loadView('exports.recap', ['batch' => $batch, 'recap' => $recap])->download($fileName)
                : $this->excel($fileName, ...$this->recapRows($recap));
        }

        $orders = $batch->orders()->filter(array_filter($request->only(['payment', 'fulfillment', 'search']), is_string(...)))->with('items')->oldest('id')->get();

        if ($format === 'pdf') {
            $this->raiseMemoryLimit();

            return Pdf::loadView('exports.orders', ['batch' => $batch, 'orders' => $orders])->setPaper('a4', 'landscape')->download($fileName);
        }

        return $this->excel($fileName, ...$this->orderRows($orders));
    }

    /**
     * A 1,000-order PDF peaks near 250 MB, over PHP's default of 128 MB. A higher or unlimited setting is kept.
     */
    private function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit !== -1 && $limit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }

    /**
     * Text goes in as text cells: the writer saves text that starts with "=" as a formula, which would run a buyer's name in Excel.
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, string|int|null>>  $rows
     */
    private function excel(string $fileName, array $header, array $rows): BinaryFileResponse
    {
        $path = sys_get_temp_dir().'/'.Str::uuid().'.xlsx';
        $writer = SimpleExcelWriter::create($path)->addHeader($header);

        foreach ($rows as $row) {
            $writer->addRow(new Row(array_values(array_map(
                fn (string|int|null $value) => is_string($value) ? new StringCell($value) : Cell::fromValue($value),
                $row,
            ))));
        }

        $writer->close();

        return response()->download($path, $fileName)->deleteFileAfterSend();
    }

    /**
     * @param  iterable<int, array{product: Product, lines: iterable<int, array{name: string, qty: int, total: int}>}>  $recap
     * @return array{0: array<int, string>, 1: array<int, array<int, string|int>>}
     */
    private function recapRows(iterable $recap): array
    {
        $rows = [];

        foreach ($recap as $product) {
            foreach ($product['lines'] as $line) {
                $rows[] = [$product['product']->name, $line['name'], $line['qty'], $line['total']];
            }
        }

        return [[__('Product'), __('Item'), __('Quantity'), __('Value (Rp)')], $rows];
    }

    /**
     * Amounts stay plain numbers so they add up in Excel.
     *
     * @param  iterable<int, Order>  $orders
     * @return array{0: array<int, string>, 1: array<int, array<int, string|int|null>>}
     */
    private function orderRows(iterable $orders): array
    {
        $rows = [];

        foreach ($orders as $order) {
            $rows[] = [
                $order->code,
                $order->created_at?->format('Y-m-d H:i'),
                $order->customer_name,
                $order->customer_whatsapp,
                $order->customer_email,
                $order->shipping_address,
                $order->items->map(fn (OrderItem $item) => "{$item->item_name} x{$item->qty}")->join('; '),
                $order->subtotal,
                $order->amount_paid,
                max($order->amountDue(), 0),
                $order->payment_status->label(),
                $order->fulfillment_status->label(),
                $order->tracking_number,
            ];
        }

        return [[
            __('Order'), __('Placed (WIB)'), __('Name'), __('WhatsApp'), __('Email'), __('Address'), __('Items'),
            __('Subtotal (Rp)'), __('Paid (Rp)'), __('Due (Rp)'), __('Payment'), __('Fulfilment'), __('Tracking number'),
        ], $rows];
    }
}
