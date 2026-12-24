<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Facades;

use Illuminate\Support\Facades\Facade as IlluminateFacade;

/**
 * @method static \stdClass call(string $method, array<string, mixed> $params = [], ?string $token = null, ?string $secret = null)
 * @method static \Braunson\FatSecret\FatSecret withProfile(string $token, string $secret)
 * @method static \stdClass searchFoods(string $query, int $page = 0, int $maxResults = 20, array<string, mixed> $options = [])
 * @method static \stdClass searchFoodsDetailed(string $query, int $page = 0, int $maxResults = 20, array<string, mixed> $options = []) Premier or higher
 * @method static \stdClass getFoodBrands(?string $startsWith = null, string $brandType = 'manufacturer', array<string, mixed> $options = []) Premier or higher
 * @method static \stdClass getFood(int|string $foodId, array<string, mixed> $options = [])
 * @method static \stdClass autocompleteFoods(string $expression, int $maxResults = 4, ?string $region = null) Premier or higher
 * @method static \stdClass findFoodByBarcode(string $barcode, array<string, mixed> $options = []) Premier or higher
 * @method static \stdClass searchRecipes(?string $query = null, int $page = 0, int $maxResults = 20, array<string, mixed> $options = [])
 * @method static \stdClass getRecipe(int|string $recipeId, array<string, mixed> $options = [])
 * @method static int dateInt(\DateTimeInterface $date)
 * @method static \stdClass profileCreate(?string $userId = null)
 * @method static \stdClass profileGetAuth(string $userId)
 * @method static \stdClass profileRequestScriptSessionKey(array<string, string> $auth, int $expires = -1, int $consumeWithin = -1, ?string $permittedReferrerRegex = null, bool $cookie = false)
 * @method static \stdClass searchIngredients(string $searchPhrase, int $page = 0, int $maxResults = 50)
 * @method static \stdClass getIngredient(int|string $ingredientId)
 *
 * @see \Braunson\FatSecret\FatSecret
 */
class FatSecret extends IlluminateFacade
{
    protected static function getFacadeAccessor(): string
    {
        return 'fatsecret';
    }
}
