<x-layouts.app :title="'Orçamento '.$quote->formattedNumber()">
    <livewire:quotes.quote-editor :quote="$quote" />
</x-layouts.app>
