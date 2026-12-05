<x-layouts.app :title="'OS '.$order->formattedNumber()">
    <livewire:service-orders.service-order-detail :order="$order" />
</x-layouts.app>
