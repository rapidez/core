<?php

namespace Rapidez\Core\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Events\ProductViewEvent;
use Rapidez\Core\Models\Config;
use Rapidez\Core\Models\Product;
use Rapidez\Core\Tests\TestCase;

class ProductTest extends TestCase
{
    #[Test]
    public function products_can_be_retrieved()
    {
        foreach (['simple', 'configurable', 'downloadable', 'grouped'] as $supportedType) {
            $this->assertInstanceOf(
                Product::class,
                Product::firstWhere('type_id', $supportedType),
                'Products of type ' . $supportedType . ' are not being retrieved.',
            );
        }
    }

    #[Test]
    public function disabled_products_cannot_be_retrieved()
    {
        $this->assertEquals(0, Product::whereAttribute('status', 0)->count(), 'Disabled products are being retrieved by default.');
    }

    #[Test]
    public function product_has_gallery()
    {
        $product = Product::find(100);

        $this->assertNotNull($product->gallery, 'Product 100 does not have a gallery.');
        $this->assertEquals(3, count($product->gallery), 'Product 100 does not have 3 images in the gallery.');
        $this->assertEquals(3, count($product->images), 'Product 100 does not have 3 images in the images collection.');
    }

    #[Test]
    public function product_can_have_children_and_multiple_parents()
    {
        $product = Product::find(45);

        $this->assertNotNull($product->children, 'Product 45 does not have children.');
        $this->assertEquals(3, count($product->children), 'Product 45 does not have 3 children.');

        // Because we don't support bundles, this product only has 1 parent instead of 2.
        // $this->assertEquals(2, count($product->children->first()->parents), 'Product 45\'s first child does not have 2 parents.');
        $this->assertEquals(1, count($product->children->first()->parents), 'Product 45\'s first child does not have 1 parent.');
    }

    #[Test]
    public function product_can_have_upsells_and_crosssells()
    {
        $product = Product::with('crosssells')->find(1578);

        $this->assertEquals(8, $product->upsells()->count(), 'Product 1578 does not have 8 upsells.');
        $this->assertEquals(4, $product->crosssells->count(), 'Product 1578 does not have 4 crosssells.');
    }

    #[Test]
    public function product_can_have_categories()
    {
        $product = Product::find(847);

        $this->assertEquals(6, $product->categoryProducts->count(), 'Product 847 does not have 6 categories attached.');
    }

    #[Test]
    public function product_has_stock_data()
    {
        $product = Product::find(99);

        $this->assertNotNull($product->stock, 'Product 99 does not have stock data.');
        $this->assertEquals(100, $product->stock->qty, 'Product 99 does not have 100 items in stock.');
        $this->assertTrue($product->stock->is_in_stock, 'Product 99 is not in stock.');
        $this->assertEquals(1, $product->stock->min_sale_qty, 'Product 99 does not have a min sale qty of 1.');
    }

    #[Test]
    public function product_can_have_options()
    {
        // TODO: We should also visually test this!
        // We could create feature tests for that
        // but Playwright is better: RAP-1541
        $product = Product::find(3);

        $name = $product->options()->create(['type' => 'field']);
        $name->titles()->create(['title' => 'Name', 'store_id' => 0]);
        $name->titles()->create(['title' => 'Naam', 'store_id' => 1]);
        $name->prices()->create(['price' => 5, 'store_id' => 0]);
        $name->prices()->create(['price' => 10, 'store_id' => 1]);

        $description = $product->options()->create(['type' => 'area']);
        $description->titles()->create(['title' => 'Description']);
        $description->prices()->create(['price' => 20, 'price_type' => 'percent']);

        $color = $product->options()->create(['type' => 'drop_down']);
        $color->titles()->create(['title' => 'Color']);

        $red = $color->values()->create();
        $red->titles()->create(['title' => 'Red', 'store_id' => 0]);
        $red->titles()->create(['title' => 'Rood', 'store_id' => 1]);
        $red->prices()->create(['price' => 1]);

        $blue = $color->values()->create();
        $blue->titles()->create(['title' => 'Blue']);
        $blue->prices()->create(['price' => 5, 'store_id' => 0]);
        $blue->prices()->create(['price' => 2.5, 'store_id' => 1]);

        $options = $product->options()->get();

        $this->assertEquals(3, $options->count());

        $this->assertEquals('Naam', $options->get(0)->title);
        $this->assertEquals('+ €10.00', $options->get(0)->price_label);

        $this->assertEquals('Description', $options->get(1)->title);
        $this->assertEquals('+ 20%', $options->get(1)->price_label);

        $dropdown = $options->get(2)->values;

        $this->assertEquals('Rood', $dropdown->get(0)->title);
        $this->assertEquals('+ €1.00', $dropdown->get(0)->price_label);

        $this->assertEquals('Blue', $dropdown->get(1)->title);
        $this->assertEquals('+ €2.50', $dropdown->get(1)->price_label);
    }

    #[Test]
    public function product_can_have_review_data()
    {
        $product = Product::find(37);

        $this->assertNotNull($product->reviewSummary, 'Product 37 does not have review data.');
        $this->assertEquals(3, $product->reviewSummary->reviews_count, 'Product 37 does not have 3 reviews in the summary.');
        $this->assertEquals(87, $product->reviewSummary->rating_summary, 'Product 37 does not have an average review score of 87 in the summary.');
    }

    #[Test]
    public function product_can_have_views()
    {
        // Enable the reports
        Config::create(['path' => 'reports/options/enabled', 'value' => 1]);
        Config::create(['path' => 'reports/options/product_view_enabled', 'value' => 1]);

        $product = Product::find(1);

        $this->assertEquals(0, $product->views()->count());

        ProductViewEvent::dispatch($product);
        ProductViewEvent::dispatch($product);

        $this->assertEquals(2, $product->views()->count());
    }

    #[Test]
    public function product_has_custom_attributes()
    {
        $product = Product::find(10);

        $this->assertEqualsCanonicalizing([8, 11], iterator_to_array($product->raw('activity')), 'Activity attribute on product 10 did not return the right values.');
        $this->assertEqualsCanonicalizing(['Gym', 'Yoga'], iterator_to_array($product->activity), 'Activity attribute on product 10 did not return the right values.');
        $this->assertEquals('Yoga, Gym', $product->label('activity'), 'Activity attribute on product 10 did not yield the right text output.');

        $this->assertEquals('Savvy Shoulder Tote', $product->label('name'), 'Name attribute on product 10 did not return the right label.');
    }

    #[Test]
    public function product_indexes_custom_attributes()
    {
        $product = Product::find(68);

        $data = $product->toSearchableArray();

        $this->assertEquals('All-Weather, Cool, Indoor, Spring, Windy', implode(', ', $data['climate']), 'Product 68 did not get indexed with the right climate data.');
        $this->assertEquals('Chaz Kangeroo Hoodie', $data['name'], 'Product 68 did not get indexed with the right name.');
    }

    #[Test]
    public function product_indexes_super_attributes()
    {
        $product = Product::find(68);

        $data = $product->toSearchableArray();
        $firstChild = $data['children'][53];

        $this->assertEqualsCanonicalizing(
            ['entity_id', 'sku', 'name', 'stock', 'thumbnail', 'media', 'prices', 'price', 'special_price'],
            array_keys($firstChild),
            'Child product under product 68 was not indexed with exactly the configured `children.*.` attributes.',
        );

        $this->assertEqualsCanonicalizing(
            ['is_in_stock'],
            array_keys($firstChild['stock']),
            'Child product under product 68 was not indexed with exactly the configured `children.*.stock.*` attributes.',
        );

        $this->assertArrayNotHasKey('size', $firstChild, 'Child product under product 68 got indexed with an attribute that is not configured.');

        $this->assertEquals('XS', $data['super_size_values'][166]->label, 'super_size_values on product 68 did not get indexed with the right labels.');
        $this->assertEquals(166, $data['super_size_values'][166]->value, 'super_size_values on product 68 did not get indexed with the right values.');
        $this->assertTrue($data['super_size_values'][166]->children->contains(53), 'super_size_values on product 68 did not get indexed with the right children data.');

        $this->assertEquals([49, 52, 56], $data['super_color'], 'super_size on product 68 did not get indexed with the right data.');
    }

    #[Test]
    public function product_indexes_child_attributes_with_wildcards()
    {
        config()->set('rapidez.searchkit.result_attributes', [
            'children.*.entity_id',
            'children.*.stock.*',
            'children.*.si*',
        ]);

        $data = Product::find(68)->toSearchableArray();
        $firstChild = $data['children'][53];

        $this->assertEqualsCanonicalizing(['entity_id', 'stock', 'size'], array_keys($firstChild), 'Wildcard child attributes did not get indexed.');
        $this->assertEquals('XS', $firstChild['size'], 'Child product under product 68 did not get indexed with the right size.');
        $this->assertContains('is_in_stock', array_keys($firstChild['stock']), 'Wildcard nested child attributes did not get indexed.');
        $this->assertGreaterThan(1, count($firstChild['stock']), 'A wildcard should keep all nested child attributes.');
    }

    #[Test]
    public function product_indexes_broader_child_paths_over_narrower_ones()
    {
        config()->set('rapidez.searchkit.result_attributes', [
            'children.*.stock.is_in_stock',
            'children.*.stock',
        ]);

        $firstChild = Product::find(68)->toSearchableArray()['children'][53];

        $this->assertGreaterThan(1, count($firstChild['stock']), 'The broader `children.*.stock` should keep all stock attributes.');
    }

    #[Test]
    public function product_indexes_all_child_attributes_without_child_paths()
    {
        config()->set('rapidez.searchkit.result_attributes', ['children']);

        $firstChild = Product::find(68)->toSearchableArray()['children'][53];

        $this->assertEquals('XS', $firstChild['size'], 'Children should keep all attributes when no `children.*.` attributes are configured.');
    }
}
