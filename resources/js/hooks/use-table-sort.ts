import { router, usePage } from '@inertiajs/react';
import { preserveSortParams, tableSortUrl } from '@/lib/table-sort';
import type { TableSortControl } from '@/lib/table-sort';

export function preserveTableSort<T extends object>(params: T) {
    return preserveSortParams(
        params,
        typeof window === 'undefined' ? '' : window.location.search,
    );
}

export default function useTableSort(
    scope: string,
    pageParameter = 'page',
): TableSortControl {
    const { props, url } = usePage();
    const sorts = props.tableSorts;

    return {
        state: sorts?.[scope] ?? null,
        onChange: (state) => {
            router.get(
                tableSortUrl(url, scope, pageParameter, state),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        },
    };
}
