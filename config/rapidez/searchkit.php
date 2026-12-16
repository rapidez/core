<?php

// See: https://www.searchkit.co/docs/api-documentation/searchkit#search_settings-configuration
return [
    // Attributes that are used to highlight the search results.
    'highlight_attributes' => [
        'name',
        'query_text',
    ],

    // Additional attributes that are used to search the results.
    // This will be merged with the searchable
    // attributes configured in Magento.
    'search_attributes' => [
        // ['field' => 'attribute_code', 'weight' => 4.0],
    ],

    // Attributes that are returned in the search result response.
    // Don't want to keep track of this? An empty array will
    // return all attributes, but that's not recommended!
    'result_attributes' => [
        'entity_id',
        'name',
        'sku',
        'has_options',
        'price',
        'special_price',
        'prices',
        'image',
        'thumbnail',
        'media',
        'url',
        'stock',

        // Used child attributes in listings. When any `children.*.` attribute
        // is configured, only these are indexed on the children, so add
        // any other child attribute you need here. Wildcards are supported,
        // e.g. `children.*.super_*`. Replace these with `children`
        // to index and return all child attributes.
        'children.*.entity_id',
        'children.*.sku',
        'children.*.name',
        'children.*.stock.is_in_stock',
        'children.*.thumbnail',
        'children.*.media',
        'children.*.prices',
        'children.*.price',
        'children.*.special_price',

        'super_*',
        'review_summary',
        'parents',
    ],

    // Extra attributes that should be a range slider. Only supports numeric values.
    'range_attributes' => [
        // 'attribute_code'
    ],

    // Additional attributes that are used to create facets.
    // From Magento only "Yes/No, Dropdown, Multiple Select and Price" attribute types
    // can be configured as filter. If you'd like to have a filter for an attribute
    // with, for example, the type of "Text", you can specify the attribute_code here.
    'facet_attributes' => [
        // ['attribute' => 'brand', 'field' => 'brand.keyword', 'type' => 'string'],
    ],

    // Attributes that are used to create filters.
    // Required so that SearchKit can keep track of the type and field of each attribute.
    'filter_attributes' => [
        ['attribute' => 'entity_id', 'field' => 'entity_id', 'type' => 'numeric'],
        ['attribute' => 'sku', 'field' => 'sku.keyword', 'type' => 'string'],
        ['attribute' => 'category_ids', 'field' => 'category_ids', 'type' => 'numeric'],
        ['attribute' => 'visibility', 'field' => 'visibility', 'type' => 'numeric'],
    ],

    // Disable fuzziness when the search query contains a number.
    'exact_numbers' => false,

    // The minimum percentage of products that should be available for a filter to be shown.
    // For example, if you have 100 products in the listing and a filter has only 5 products available,
    // the filter will not be shown because it is only available for 5% of the products.
    'min_filter_product_percentage' => 10,

    // Additional sorting options to be added to the product listings
    // Given directions can only be an array of 'asc' and/or 'desc'
    // Order shown here will be the order shown in the dropdown (including the order of the given directions!)
    'sorting' => [
        'created_at' => ['desc'],
    ],
];
