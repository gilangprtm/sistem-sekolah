export type TableSortState = {
    key: string;
    direction: 'asc' | 'desc';
} | null;

export type TableSortControl = {
    state: TableSortState;
    onChange: (state: TableSortState) => void;
};

export function nextTableSort(
    state: TableSortState,
    key: string,
): TableSortState {
    if (state?.key !== key) {
        return { key, direction: 'asc' };
    }

    return state.direction === 'asc' ? { key, direction: 'desc' } : null;
}

export function tableSortUrl(
    currentUrl: string,
    scope: string,
    pageParameter: string,
    state: TableSortState,
): string {
    const url = new URL(currentUrl, 'http://localhost');
    url.searchParams.delete(`${scope}_sort`);
    url.searchParams.delete(`${scope}_direction`);

    if (state !== null) {
        url.searchParams.set(`${scope}_sort`, state.key);
        url.searchParams.set(`${scope}_direction`, state.direction);
    }

    url.searchParams.set(pageParameter, '1');

    return `${url.pathname}${url.search}${url.hash}`;
}

export function preserveSortParams<T extends object>(
    params: T,
    search: string,
) {
    const sorts: Record<string, string> = {};

    for (const [key, value] of new URLSearchParams(search)) {
        if (key.endsWith('_sort') || key.endsWith('_direction')) {
            sorts[key] = value;
        }
    }

    return { ...sorts, ...params };
}
