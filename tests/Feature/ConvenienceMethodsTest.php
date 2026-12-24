<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Tests\Feature;

use Braunson\FatSecret\Facades\FatSecret;
use Braunson\FatSecret\Tests\TestCase;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class ConvenienceMethodsTest extends TestCase
{
    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('methods')]
    public function test_the_method_sends_the_documented_parameters(Closure $call, array $expected): void
    {
        Http::preventStrayRequests();
        Http::fake([self::BASE_URL => Http::response(['ok' => true])]);

        $this->assertTrue($call()->ok);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($expected): bool {
            $sent = array_filter(
                $request->data(),
                fn (string $key): bool => ! str_starts_with($key, 'oauth_'),
                ARRAY_FILTER_USE_KEY,
            );

            $this->assertEquals($expected + ['format' => 'json'], $sent);

            return true;
        });
    }

    /**
     * @return array<string, array{0: Closure, 1: array<string, string>}>
     */
    public static function methods(): array
    {
        return [
            'searchFoods defaults' => [
                fn () => FatSecret::searchFoods('oat milk'),
                ['method' => 'foods.search', 'search_expression' => 'oat milk', 'page_number' => '0', 'max_results' => '20'],
            ],
            'searchFoods with options' => [
                fn () => FatSecret::searchFoods('oat', 2, 10, ['region' => 'CA', 'language' => 'fr', 'max_results' => 50]),
                ['method' => 'foods.search', 'search_expression' => 'oat', 'page_number' => '2', 'max_results' => '10', 'region' => 'CA', 'language' => 'fr'],
            ],
            'searchFoodsDetailed defaults' => [
                fn () => FatSecret::searchFoodsDetailed('toast'),
                ['method' => 'foods.search.v6', 'search_expression' => 'toast', 'page_number' => '0', 'max_results' => '20'],
            ],
            'searchFoodsDetailed with options' => [
                fn () => FatSecret::searchFoodsDetailed('toast', 3, 50, ['food_type' => 'brand', 'include_food_images' => true, 'page_number' => 9]),
                ['method' => 'foods.search.v6', 'search_expression' => 'toast', 'page_number' => '3', 'max_results' => '50', 'food_type' => 'brand', 'include_food_images' => 'true'],
            ],
            'getFoodBrands defaults' => [
                fn () => FatSecret::getFoodBrands(),
                ['method' => 'food_brands.get.v2', 'brand_type' => 'manufacturer'],
            ],
            'getFoodBrands with arguments' => [
                fn () => FatSecret::getFoodBrands('k', 'restaurant', ['region' => 'AU']),
                ['method' => 'food_brands.get.v2', 'starts_with' => 'k', 'brand_type' => 'restaurant', 'region' => 'AU'],
            ],
            'getFood' => [
                fn () => FatSecret::getFood(33691, ['flag_default_serving' => true]),
                ['method' => 'food.get.v6', 'food_id' => '33691', 'flag_default_serving' => 'true'],
            ],
            'autocompleteFoods defaults' => [
                fn () => FatSecret::autocompleteFoods('chic'),
                ['method' => 'foods.autocomplete.v2', 'expression' => 'chic', 'max_results' => '4'],
            ],
            'autocompleteFoods with a region' => [
                fn () => FatSecret::autocompleteFoods('chic', 10, 'AU'),
                ['method' => 'foods.autocomplete.v2', 'expression' => 'chic', 'max_results' => '10', 'region' => 'AU'],
            ],
            'findFoodByBarcode EAN-13' => [
                fn () => FatSecret::findFoodByBarcode('5000112637922'),
                ['method' => 'food.find_id_for_barcode.v3', 'barcode' => '5000112637922'],
            ],
            'findFoodByBarcode UPC-A with spaces' => [
                fn () => FatSecret::findFoodByBarcode('0 41570-05462 1', ['region' => 'US']),
                ['method' => 'food.find_id_for_barcode.v3', 'barcode' => '0041570054621', 'region' => 'US'],
            ],
            'findFoodByBarcode EAN-8' => [
                fn () => FatSecret::findFoodByBarcode('96385074'),
                ['method' => 'food.find_id_for_barcode.v3', 'barcode' => '0000096385074'],
            ],
            'searchRecipes defaults' => [
                fn () => FatSecret::searchRecipes(),
                ['method' => 'recipes.search.v3', 'page_number' => '0', 'max_results' => '20'],
            ],
            'searchRecipes with options' => [
                fn () => FatSecret::searchRecipes('soup', 1, 5, ['calories.to' => 400, 'must_have_images' => true, 'sort_by' => 'newest']),
                ['method' => 'recipes.search.v3', 'search_expression' => 'soup', 'page_number' => '1', 'max_results' => '5', 'calories.to' => '400', 'must_have_images' => 'true', 'sort_by' => 'newest'],
            ],
            'getRecipe' => [
                fn () => FatSecret::getRecipe('91'),
                ['method' => 'recipe.get.v2', 'recipe_id' => '91'],
            ],
        ];
    }

    #[DataProvider('badBarcodes')]
    public function test_a_barcode_that_is_not_valid_is_refused(string $barcode): void
    {
        Http::fake();

        try {
            FatSecret::findFoodByBarcode($barcode);
            $this->fail('No exception was thrown.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function badBarcodes(): array
    {
        return [[''], ['1234567'], ['12345678901234'], ['50001126379AB'], ["5000112637922\n&method=x"]];
    }

    public function test_options_cannot_set_reserved_parameters(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        FatSecret::getFood(1, ['method' => 'profile.create']);
    }

    public function test_date_int_is_the_number_of_days_since_1970(): void
    {
        $this->assertSame(0, FatSecret::dateInt(new DateTimeImmutable('1970-01-01')));
        $this->assertSame(1, FatSecret::dateInt(new DateTimeImmutable('1970-01-02 23:59:59')));
        $this->assertSame(19723, FatSecret::dateInt(new DateTimeImmutable('2024-01-01')));
        $this->assertSame(-1, FatSecret::dateInt(new DateTimeImmutable('1969-12-31')));
    }

    public function test_date_int_uses_the_calendar_date_and_not_the_time_zone(): void
    {
        $sydney = new DateTimeImmutable('2024-01-01 00:30:00', new DateTimeZone('Australia/Sydney'));
        $honolulu = new DateTimeImmutable('2024-01-01 23:30:00', new DateTimeZone('Pacific/Honolulu'));

        $this->assertSame(19723, FatSecret::dateInt($sydney));
        $this->assertSame(19723, FatSecret::dateInt($honolulu));
    }
}
