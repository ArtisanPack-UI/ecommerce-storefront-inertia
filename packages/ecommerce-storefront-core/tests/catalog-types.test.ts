import type {
  StorefrontFilterGroup,
  StorefrontHeaderSearchResults,
  StorefrontSearchListing,
} from '../src';

/*
 * Type-level fixtures in the shapes the server's catalog presenters send
 * (`tsc` checks them through `npm run type-check`), plus a runtime check
 * that the filter group union narrows on `type`.
 */

const groups: StorefrontFilterGroup[] = [
  {
    key: 'category',
    type: 'category',
    label: 'Category',
    param: 'category',
    options: [
      { value: 'shoes', label: 'Shoes', count: 3, depth: 0, selected: false, disabled: false },
    ],
  },
  {
    key: 'attr.colour',
    type: 'attribute',
    attribute: 'colour',
    label: 'Colour',
    param: 'attr[colour][]',
    options: [
      {
        value: 'red',
        label: 'Red',
        count: 2,
        color: '#ff0000',
        image: null,
        selected: true,
        disabled: false,
      },
    ],
  },
  {
    key: 'in_stock',
    type: 'toggle',
    label: 'In stock only',
    param: 'in_stock',
    count: 3,
    selected: false,
    disabled: false,
  },
  {
    key: 'price',
    type: 'price',
    label: 'Price',
    param: 'price_min',
    min: 3000,
    max: 9000,
    step: 100,
    currency: 'USD',
    from: null,
    to: 8000,
  },
];

const listing: StorefrontSearchListing = {
  heading: null,
  filterable: true,
  products: [],
  total: 0,
  pagination: {
    currentPage: 1,
    lastPage: 1,
    perPage: 24,
    total: 0,
    from: null,
    to: null,
    prevUrl: null,
    nextUrl: null,
  },
  sort: 'relevance',
  sorts: [{ value: 'relevance', label: 'Relevance' }],
  perPage: 24,
  perPageValues: [12, 24, 48],
  currency: 'USD',
  groups,
  activeFilters: [
    { group: 'attr.colour', value: 'red', label: 'Colour: Red', removeUrl: '/shop/search?q=linen' },
  ],
  filtered: true,
  state: { q: 'linen', attr: { colour: ['red'] } },
  urls: { base: '/shop/search', clear: '/shop/search?q=linen' },
  addToCartUrl: null,
  term: 'linen',
  searched: true,
  suggestions: [{ term: 'linen shirt', url: '/shop/search?q=linen+shirt' }],
  resultsLabel: '0 results',
  emptyState: { key: 'no-results', icon: 'search', title: 'No results', description: '', tips: [] },
  error: null,
  browseUrl: '/shop',
};

const suggestions: StorefrontHeaderSearchResults = {
  term: 'mug',
  state: 'results',
  error: null,
  products: [],
  categories: [
    {
      id: 1,
      name: 'Mugs',
      parts: [
        { text: 'Mug', match: true },
        { text: 's', match: false },
      ],
      url: null,
    },
  ],
  total: 0,
  searchUrl: '/shop/search',
  allUrl: '/shop/search?q=mug',
};

describe('catalog prop types', () => {
  it('narrows a filter group on its type', () => {
    const ranges = listing.groups.flatMap((group) =>
      'price' === group.type ? [group.max - group.min] : [],
    );

    expect(ranges).toEqual([6000]);
    expect(suggestions.categories[0]?.parts.filter((part) => part.match)).toHaveLength(1);
  });
});
