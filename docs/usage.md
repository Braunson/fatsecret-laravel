# Usage

All examples use the facade. You can also inject `Braunson\FatSecret\FatSecret` or call `app('fatsecret')`.

```php
use Braunson\FatSecret\Facades\FatSecret;
```

## Responses

Each method returns the JSON response of FatSecret as a `stdClass` object. The package does not change the data.
Two properties of the FatSecret format are important:

- Numbers are strings (`"total_results": "220"`).
- A list with one item is an object, not an array. Use `Arr::wrap()` if you always want an array:

```php
use Illuminate\Support\Arr;

$result = FatSecret::searchFoods('oat milk');

foreach (Arr::wrap($result->foods->food ?? []) as $food) {
    // $food->food_id, $food->food_name, $food->food_description, ...
}
```

## Foods

```php
// foods.search: page numbers start at 0, FatSecret permits a maximum of 50 results
$result = FatSecret::searchFoods('chicken breast', page: 0, maxResults: 20);

// food.get.v6
$food = FatSecret::getFood(33691)->food;

foreach (Arr::wrap($food->servings->serving) as $serving) {
    echo "{$serving->serving_description}: {$serving->calories} kcal";
}
```

The last argument of these methods is an array of more parameters:

```php
// Premier or higher (Premier Free, Premier)
FatSecret::getFood(33691, ['flag_default_serving' => true, 'include_food_images' => true]);

// Paid Premier plan with localization
FatSecret::searchFoods('lait', options: ['region' => 'FR', 'language' => 'fr']);
```

### Premier or higher

These methods need the Premier Free or the Premier plan. With OAuth 2.0, they also need the `premier` scope,
and the barcode method needs the `barcode` scope (`FATSECRET_SCOPE="basic premier barcode"`). On a Basic
account, FatSecret returns an error and the package throws an `ApiException`.

```php
// foods.autocomplete.v2: a maximum of 10 suggestions
$suggestions = Arr::wrap(FatSecret::autocompleteFoods('chick', 6)->suggestions->suggestion ?? []);

// food.find_id_for_barcode.v3
$food = FatSecret::findFoodByBarcode('722252266194')->food;

// foods.search.v6: each food has its servings. The response has a different structure from searchFoods().
$result = FatSecret::searchFoodsDetailed('toast', maxResults: 10, options: ['flag_default_serving' => true]);

foreach (Arr::wrap($result->foods_search->results->food ?? []) as $food) {
    // $food->food_id, $food->food_name, $food->servings->serving, ...
}

// food_brands.get.v2: brand types are "manufacturer", "restaurant" and "supermarket"
$brands = FatSecret::getFoodBrands('k', 'restaurant');
```

`findFoodByBarcode()` accepts UPC-A, EAN-8 and EAN-13 barcodes, with or without spaces and hyphens, and changes
them to the 13 digits that FatSecret wants. Change a UPC-E barcode to UPC-A before the call. FatSecret returns
error 211 (an `ApiException`) if it does not know the barcode.

`searchIngredients()` and `getIngredient()` are the names of version 5. They continue to work. `getIngredient()`
uses version 1 of `food.get`, so that its response does not change.

## Recipes

```php
// recipes.search.v3
$result = FatSecret::searchRecipes('soup', page: 0, maxResults: 10, options: [
    'must_have_images' => true,
    'calories.to' => 400,
    'prep_time.to' => 30,
    'sort_by' => 'caloriesPerServingAscending',
]);

foreach (Arr::wrap($result->recipes->recipe ?? []) as $recipe) {
    echo $recipe->recipe_name;
}

// recipe.get.v2
$recipe = FatSecret::getRecipe(91)->recipe;
```

## Call any method

`call()` sends a request to any [FatSecret method](https://platform.fatsecret.com/docs/guides). Give the method
name and its parameters:

```php
$types = FatSecret::call('recipe_types.get.v2');
```

The version of a method is part of its name: `food.get` is version 1 and `food.get.v6` is version 6. The
FatSecret page of each method shows the name.

Rules for parameters:

- Names must start with a letter and have only letters, digits, underscores and dots (for example
  `calories.from`).
- Values must be strings, numbers or booleans. Booleans are sent as `true` and `false`.
- `null` values are not sent.
- You cannot set `method`, `format` or a parameter that starts with `oauth_`. The package sets them.
- The response format is always JSON.

## Profiles

A profile is a FatSecret user that belongs to your application. Profile calls are signed with OAuth 1.0.

```php
// Create a profile for one of your users and keep the credentials
$profile = FatSecret::profileCreate((string) $user->id)->profile;

$user->update([
    'fatsecret_token' => $profile->auth_token,
    'fatsecret_secret' => $profile->auth_secret, // use the "encrypted" cast
]);

// Get the credentials again later
$profile = FatSecret::profileGetAuth((string) $user->id)->profile;
```

Make calls for the profile:

```php
$client = FatSecret::withProfile($user->fatsecret_token, $user->fatsecret_secret);

$entries = $client->call('food_entries.get.v2', ['date' => FatSecret::dateInt(today())]);
$weight = $client->call('weights.get_month.v2', ['date' => FatSecret::dateInt(now()->subMonth())]);
```

FatSecret dates are the number of days since 1 January 1970. `FatSecret::dateInt()` changes a `DateTime` or
Carbon object to this number. It uses the calendar date of the object and ignores its time zone.

`withProfile()` returns a new client. The shared client does not change, so it is safe in queue workers and
Octane. For one call, you can give the token and the secret to `call()`:

```php
FatSecret::call('food_entries.get.v2', ['date' => FatSecret::dateInt(today())], $token, $secret);
```

## Error handling

```php
use Braunson\FatSecret\Exceptions\ApiException;
use Braunson\FatSecret\Exceptions\TransportException;
use Braunson\FatSecret\FatSecretException;

try {
    $food = FatSecret::getFood($id);
} catch (ApiException $e) {
    match ($e->getCode()) {
        106 => abort(404),                    // Invalid ID
        11, 12 => abort(429),                 // Rate limit
        default => throw $e,
    };
} catch (TransportException $e) {
    // Timeout or network failure: $e->getMessage() has the cause, $e->status the HTTP status (or null)
} catch (FatSecretException $e) {
    // All other package errors
}
```

The codes are in the [FatSecret error code list](https://platform.fatsecret.com/docs/guides/error-codes).
The package does not send a request again after an error, with one exception: an OAuth 2.0 token that FatSecret
rejects is replaced one time.

## Tests in your application

The package uses the Laravel HTTP client. Use `Http::fake()`:

```php
use Braunson\FatSecret\Facades\FatSecret;
use Illuminate\Support\Facades\Http;

Http::fake([
    'platform.fatsecret.com/*' => Http::response(['food' => ['food_id' => '33691', 'food_name' => 'Chicken']]),
]);

$this->assertSame('Chicken', FatSecret::getFood(33691)->food->food_name);

Http::assertSent(fn ($request) => $request['method'] === 'food.get.v6' && $request['food_id'] === '33691');
```

An API error:

```php
Http::fake([
    'platform.fatsecret.com/*' => Http::response(['error' => ['code' => 106, 'message' => 'Invalid ID']]),
]);
```

You can also replace the client behind the facade: `FatSecret::shouldReceive('getFood')->andReturn($object);`
This does not change a client that you inject as `Braunson\FatSecret\FatSecret`. For that, use `Http::fake()` or
`$this->mock(\Braunson\FatSecret\FatSecret::class)`.
