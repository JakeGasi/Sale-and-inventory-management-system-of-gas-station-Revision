<div class="station-table-pagination no-print">
    <p class="small text-secondary mb-0">
        @if($paginator->isNotEmpty())
            Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }} {{ Str::plural('record', $paginator->total()) }}
        @else
            Showing 0 of {{ number_format($paginator->total()) }} {{ Str::plural('record', $paginator->total()) }}
        @endif
    </p>

    @if($paginator->hasPages())
        <nav aria-label="{{ $label }} pagination">
            <ul class="pagination">
                @if($paginator->onFirstPage())
                    <li class="page-item disabled" aria-disabled="true"><span class="page-link">Previous</span></li>
                @else
                    <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a></li>
                @endif

                @foreach($elements as $element)
                    @if(is_string($element))
                        <li class="page-item disabled" aria-hidden="true"><span class="page-link">{{ $element }}</span></li>
                    @else
                        @foreach($element as $page => $url)
                            @if($page === $paginator->currentPage())
                                <li class="page-item active" aria-current="page"><span class="page-link">{{ $page }}</span></li>
                            @else
                                <li class="page-item"><a class="page-link" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a></li>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                @if($paginator->hasMorePages())
                    <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a></li>
                @else
                    <li class="page-item disabled" aria-disabled="true"><span class="page-link">Next</span></li>
                @endif
            </ul>
        </nav>
    @endif
</div>
