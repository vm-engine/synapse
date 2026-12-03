<x-synapse-panel :title="$label">
    @if ($rows === [])
        <x-synapse-empty-state
            icon="ph ph-list"
            :title="$emptyText"
        />
    @else
        <ul class="divide-y divide-gray-100 px-5 sm:px-6 dark:divide-gray-800">
            @foreach ($rows as $row)
                <li class="flex items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        @if (isset($row['url']))
                            <a
                                class="block truncate text-sm font-medium hover:text-brand-500"
                                href="{{ $row['url'] }}"
                                wire:navigate
                            >{{ $row['title'] }}</a>
                        @else
                            <span class="block truncate text-sm font-medium">{{ $row['title'] }}</span>
                        @endif
                        @isset($row['subtitle'])
                            <p class="truncate text-xs text-gray-500">{{ $row['subtitle'] }}</p>
                        @endisset
                    </div>
                    @isset($row['badge'])
                        <x-synapse-badge
                            color="gray"
                            size="sm"
                        >{{ $row['badge'] }}</x-synapse-badge>
                    @endisset
                </li>
            @endforeach
        </ul>
    @endif
</x-synapse-panel>
