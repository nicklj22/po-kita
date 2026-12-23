<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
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
     * A PDF of 2,000 orders already needs 432 MB, close to the limit that raiseMemoryLimit() sets.
     */
    private const MAX_PDF_ORDERS = 2000;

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

        abort_if($report === 'labels' && $format !== 'pdf', 404);

        $batch->expireOverdueOrders();

        $filters = array_filter($request->only(['payment', 'fulfillment', 'search']), is_string(...));
        $orders = $batch->orders()->filter($filters)
            ->when($report === 'labels', fn (Builder $query) => $this->needsLabel($query, isset($filters['fulfillment']), $batch))
            ->with('items')->oldest('id')->get();

        if ($report === 'labels' && $orders->isEmpty()) {
            return back()->withErrors(['export' => __('No labels to print: only paid orders that are not sent yet get one. Choose a fulfilment status to print other labels again.')]);
        }

        if ($format === 'pdf') {
            if ($orders->count() > self::MAX_PDF_ORDERS) {
                return back()->withErrors(['export' => __('A PDF holds at most :max orders. Filter the list first, or download the Excel file.', ['max' => self::MAX_PDF_ORDERS])]);
            }

            $this->raiseMemoryLimit();

            return $report === 'labels'
                ? Pdf::loadView('exports.labels', ['batch' => $batch, 'orders' => $orders])->setPaper('a4')->download($fileName)
                : Pdf::loadView('exports.orders', ['batch' => $batch, 'orders' => $orders])->setPaper('a4', 'landscape')->download($fileName);
        }

        return $this->excel($fileName, ...$this->orderRows($orders));
    }

    /**
     * Orders with money received that are not sent yet. With a fulfilment filter the seller picks the step, to print a label again.
     * A cancelled PO sends nothing any more.
     *
     * @param  Builder<Order>  $query
     */
    private function needsLabel(Builder $query, bool $stepChosen, Batch $batch): void
    {
        $query->committed();

        $notSent = [FulfillmentStatus::Pending, FulfillmentStatus::Processing, FulfillmentStatus::Ready];

        if (! $stepChosen) {
            $query->whereIn('fulfillment_status', $notSent);
        }

        if ($batch->status === BatchStatus::Cancelled) {
            $query->whereNotIn('fulfillment_status', $notSent);
        }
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
     * What the buyer still has to pay: nothing once the order or its PO is cancelled, or the order expired, so the column adds up.
     */
    private function amountOwed(Order $order): int
    {
        return $order->fulfillment_status === FulfillmentStatus::Cancelled || $order->batch->status === BatchStatus::Cancelled
            || $order->payment_status === PaymentStatus::Expired
            ? 0
            : max($order->amountDue(), 0);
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
                $order->delivery_method->label(),
                $order->shipping_address,
                $order->items->filter(fn (OrderItem $item) => $item->availableQty() > 0)->map(fn (OrderItem $item) => "{$item->item_name} x{$item->availableQty()}")->join('; '),
                $order->subtotal,
                $order->shipping_fee,
                $order->total(),
                $order->amountKept(),
                $this->amountOwed($order),
                $order->paymentLabel(),
                $order->fulfillment_status->label(),
                $order->tracking_number,
            ];
        }

        return [[
            __('Order'), __('Placed (WIB)'), __('Name'), __('WhatsApp'), __('Email'), __('Delivery'), __('Address'), __('Items'),
            __('Subtotal (Rp)'), __('Shipping (Rp)'), __('Total (Rp)'), __('Paid (Rp)'), __('Due (Rp)'), __('Payment'), __('Fulfilment'), __('Tracking number'),
        ], $rows];
    }
}
