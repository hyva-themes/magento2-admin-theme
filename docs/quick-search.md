# Quick Search

Quick Search is the admin's command palette. Open it from the sidebar or with **Ctrl+K** / **⌘K** to jump to a menu page, a setting or a record, or to run an action. It belongs to `Hyva_AdminImprovements` and works only while Hyvä Admin is switched on.

**Everything** shows a few matches from every source: menu destinations and settings first, then records and actions. A category tab, such as **Orders**, searches more fields of that source and shows more matches. The store-view selector limits records and Configuration links to one store view.

Each source is a **provider**. Providers and **actions** are registered in `di.xml`, so a module can add its own without changing this package. Every provider and action checks the admin's ACL permissions, and the results respect the admin role's store restriction.

The public API is the `Hyva\AdminImprovements\Api\QuickSearch` namespace and `Hyva\AdminImprovements\Model\QuickSearch\Provider\CollectionSearch`, all marked `@api`.

## Add a provider without PHP

`CollectionSearch` searches one database collection. Configure it as a virtual type and register the virtual type as a provider. This example, in a module's `etc/adminhtml/di.xml`, searches URL rewrites:

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:ObjectManager/etc/config.xsd">
    <virtualType name="Vendor\Module\Model\QuickSearch\UrlRewriteSearch"
                 type="Hyva\AdminImprovements\Model\QuickSearch\Provider\CollectionSearch">
        <arguments>
            <argument name="collectionFactory" xsi:type="object">Magento\UrlRewrite\Model\ResourceModel\UrlRewriteCollectionFactory</argument>
            <argument name="category" xsi:type="string">url_rewrites</argument>
            <argument name="label" xsi:type="string">URL Rewrites</argument>
            <argument name="resource" xsi:type="string">Magento_UrlRewrite::urlrewrite</argument>
            <argument name="typeLabel" xsi:type="string">URL Rewrite</argument>
            <argument name="route" xsi:type="string">adminhtml/url_rewrite/edit</argument>
            <argument name="routeIdParam" xsi:type="string">id</argument>
            <argument name="idField" xsi:type="string">main_table.url_rewrite_id</argument>
            <argument name="titleField" xsi:type="string">main_table.request_path</argument>
            <argument name="contextFields" xsi:type="array">
                <item name="target" xsi:type="string">main_table.target_path</item>
            </argument>
            <argument name="quickFields" xsi:type="array">
                <item name="request" xsi:type="string">main_table.request_path</item>
            </argument>
            <argument name="deepFields" xsi:type="array">
                <item name="request" xsi:type="string">main_table.request_path</item>
                <item name="target" xsi:type="string">main_table.target_path</item>
            </argument>
            <argument name="storeField" xsi:type="string">main_table.store_id</argument>
            <argument name="minQueryLength" xsi:type="number">2</argument>
            <argument name="icon" xsi:type="string">navigation</argument>
        </arguments>
    </virtualType>
    <type name="Hyva\AdminImprovements\Model\QuickSearch\Search">
        <arguments>
            <argument name="providers" xsi:type="array">
                <item name="url_rewrites" xsi:type="object">Vendor\Module\Model\QuickSearch\UrlRewriteSearch</item>
            </argument>
        </arguments>
    </type>
</config>
```

Add `Hyva_AdminImprovements` to the `<sequence>` in your module's `etc/module.xml`.

| Argument | Required | Meaning |
| --- | --- | --- |
| `collectionFactory` | yes | Any object whose `create()` returns a database collection (`Magento\Framework\Data\Collection\AbstractDb`). Magento generates `…CollectionFactory` classes for you. |
| `category` | yes | Category ID, which is also the tab. See [Rules](#rules). |
| `label` | yes | Tab label, in English. It is translated when shown. |
| `resource` | yes | ACL resource the admin needs. An empty value hides the provider. |
| `typeLabel` | yes | Label shown beside each result, in English. It is translated when shown. |
| `route` | yes | Backend route of the page a result opens. The URL is signed like every other admin link. |
| `titleField` | yes | Column shown as the result title. An empty title shows "`typeLabel` #`id`". |
| `idField` | no | Column holding the record ID. Default: `main_table.` followed by the collection's ID field name. |
| `routeIdParam` | no | Route parameter that receives the ID. Default: `id`. |
| `contextFields` | no | Columns shown under the title, joined with a dot. Empty values are left out. |
| `quickFields` | no | Columns matched from the start of the value in **Everything**. Default: the title field. |
| `deepFields` | no | Columns matched anywhere in the value in the category tab. Default: the quick fields. |
| `storeField` | no | Store view ID column. See below. |
| `websiteField` | no | Website ID column, used only when `storeField` is not set. |
| `minQueryLength` | no | Shortest query that runs. Default: `2`. `0` lists the newest records before anything is typed. |
| `icon` | no | One of the icon names in [Icons](#icons). |

Fields are column identifiers on the collection's select, written as `column` or `alias.column`, such as `main_table.title`. They are quoted, and search values are escaped for `LIKE`. Results are sorted by ID, newest first.

Store scope works like the built-in providers:

- With `storeField`, results are limited to the store views of a restricted role, or to the selected store view. With no restriction and **All store views** selected, nothing is filtered.
- With only `websiteField`, the same applies to the websites of those store views.
- With neither, the provider shows results only to admins without a store restriction. A restricted role gets no results. Use this for data that does not belong to a store, or that is linked to stores through another table.

For EAV collections, such as customers or products, set `idField` and the other fields with the `e.` alias and use static attributes only. Write a PHP provider when you need joins or attribute values.

## Add a provider in PHP

Implement `SearchProviderInterface` and register the class like the virtual type above.

```php
<?php
declare(strict_types=1);

namespace Vendor\Returns\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;
use Vendor\Returns\Model\ResourceModel\Request\CollectionFactory;

class Returns implements SearchProviderInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly CollectionFactory $collectionFactory,
        private readonly Helper $dbHelper,
        private readonly UrlInterface $backendUrl
    ) {
    }

    public function getCategory(): string
    {
        return 'returns';
    }

    public function getLabel(): string
    {
        return (string) __('Returns');
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Vendor_Returns::returns');
    }

    public function search(SearchContext $context): array
    {
        if (!$context->pinIds && mb_strlen($context->query) < 2) {
            return [];
        }
        if ($context->allowedStoreIds === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $stores = $context->allowedStoreIds ?? ($context->storeId === null ? null : [$context->storeId]);
        if ($stores !== null) {
            $collection->addFieldToFilter('main_table.store_id', ['in' => $stores]);
        }
        if ($context->pinIds) {
            $collection->addFieldToFilter('main_table.entity_id', ['in' => $context->pinIds]);
        } else {
            $position = $context->deep ? 'any' : 'start';
            $pattern = $this->dbHelper->escapeLikeValue($context->query, ['position' => $position]);
            $collection->addFieldToFilter('main_table.increment_id', ['like' => $pattern]);
        }
        $collection->setOrder('main_table.entity_id', 'DESC')->setPageSize($context->limit)->setCurPage(1);

        $results = [];
        foreach ($collection as $request) {
            $results[] = SearchResult::link(
                (string) __('Return #%1', $request->getIncrementId()),
                $this->backendUrl->getUrl('vendor_returns/request/edit', ['id' => $request->getId()]),
                [(string) $request->getStatus()],
                (string) __('Return'),
                (string) $request->getId()
            );
        }

        return $results;
    }
}
```

`SearchResult::link($title, $url, $context, $type, $pinId, $icon)` makes a destination. Build `$url` with `Magento\Backend\Model\UrlInterface` so it carries the secret key. Pass `$pinId` to let the admin star the result; see [Rules](#rules).

To show results in **Everything** but not as a tab, add the category to the `hiddenCategories` argument of `Search`. Navigation and Settings use this.

## Add an action

An action is one class and one `di.xml` item. Implement `DescribedSearchActionInterface`:

```php
<?php
declare(strict_types=1);

namespace Vendor\Module\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\DescribedSearchActionInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Magento\Catalog\Model\Product\Image;
use Magento\Framework\AuthorizationInterface;

class FlushImageCache implements DescribedSearchActionInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Image $image
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed('Magento_Backend::cache');
    }

    public function getTitle(): string
    {
        return (string) __('Flush Catalog Images Cache');
    }

    public function getDescription(): string
    {
        return (string) __('Removes resized product images');
    }

    public function getKeywords(): array
    {
        return [(string) __('Clear image cache'), (string) __('Resized images')];
    }

    public function isGlobal(): bool
    {
        return true;
    }

    public function getConfirmation(): string
    {
        return (string) __('Remove all resized product images? They are created again when needed.');
    }

    public function execute(SearchContext $context): string
    {
        $this->image->clearCache();

        return (string) __('The image cache was cleaned.');
    }
}
```

```xml
<type name="Hyva\AdminImprovements\Model\QuickSearch\Actions">
    <arguments>
        <argument name="actions" xsi:type="array">
            <item name="vendor_flush_image_cache" xsi:type="object">Vendor\Module\Model\QuickSearch\FlushImageCache</item>
        </argument>
    </arguments>
</type>
```

The built-in Registered Actions provider (`registered_actions`) lists the action under **Actions** when the query appears in its title or one of its keywords, ignoring case. An empty query suggests it. Selecting it shows the confirmation text and the scope (**All store views** when `isGlobal()` is true, otherwise the selected store view) before **Run action**.

`execute()` receives a `SearchContext` with the selected `storeId` and `websiteId` and the role's `allowedStoreIds` and `allowedWebsiteIds`. It runs only after `isAllowed()` passes again on the server. If the action changes store-scoped data, check those IDs yourself. Throw `Magento\Framework\Exception\LocalizedException` to show its message to the admin; any other exception is logged and shown as "Could not run the action."

An action that implements only `SearchActionInterface` needs a provider that returns `SearchResult::action($title, $actionCode, $context, $type, $global, $icon)`. The built-in **Flush Magento Cache** action works that way.

## Ordering

Providers run, and their results appear, in sort order. A provider without a sort order gets ten times its position in the `providers` argument, in the order Magento merges `di.xml` files:

| Code | Sort order | Category |
| --- | --- | --- |
| `navigation` | 10 | `navigation` (no tab) |
| `settings` | 20 | `settings` (no tab) |
| `orders_to_ship` | 30 | `orders` |
| `orders` | 40 | `orders` |
| `products` | 50 | `products` |
| `customers` | 60 | `customers` |
| `cms_pages` | 70 | `content` |
| `cms_blocks` | 80 | `content` |
| `cache_actions` | 90 | `actions` |
| `workflow_actions` | 100 | `actions` |
| `registered_actions` | 110 | `actions` |

Providers from other modules follow from 120 on. To place one elsewhere, give it a sort order. Equal sort orders keep their declared order.

```xml
<type name="Hyva\AdminImprovements\Model\QuickSearch\Search">
    <arguments>
        <argument name="sortOrders" xsi:type="array">
            <item name="url_rewrites" xsi:type="number">45</item>
        </argument>
    </arguments>
</type>
```

Tabs appear in the order of the first provider of each category.

A search stops starting providers once it has taken 800 ms, and the remaining providers are skipped. The response is then marked `partial`, and the palette says that some results are unavailable. Change the limit with the `timeBudgetMs` argument of `Search`; `0` turns it off. Favourites are always resolved in full.

## Rules

- **Provider code.** The item name in the `providers` argument is the provider code. It must match `[a-zA-Z0-9_-]{1,64}`. A favourite is stored in the browser as `code|pinId`, so renaming a provider loses the favourites saved for it. Keep codes stable.
- **Pin IDs.** A pin ID must match `[a-zA-Z0-9_/.:+-]{1,192}` and must not be sensitive: it is kept in the browser's local storage. Use the entity ID or a configuration path. When `$context->pinIds` is not empty, return the records with those IDs, still applying the ACL and the store restriction, and ignore the query. An admin can keep up to 12 favourites.
- **Category IDs.** A category ID must match `[a-z][a-z0-9_-]{0,63}`. `all` is reserved for **Everything**. A provider with any other category gets no tab, and a warning is logged; its results still appear in **Everything**. Providers that share a category ID share a tab, labelled by the first.
- **Action codes.** An action code must match `[a-z][a-z0-9_-]{0,63}`. Registered Actions ignores actions with other codes, and the run endpoint refuses them.
- **Store scope.** `allowedStoreIds` and `allowedWebsiteIds` are `null` when the role is not restricted. A list, possibly narrowed to the selected store view, means only those IDs are allowed. An empty list means none are, and the provider must return nothing. `storeId` and `websiteId` are the selected store view and its website, or `null` for **All store views**.
- **Query length.** The endpoint accepts up to 120 characters. The palette sends nothing for a single character. Record providers return nothing below 2 characters, unless resolving favourites. An empty query asks for suggestions: return only cheap, useful records, or nothing.
- **Limits.** `$context->limit` is 4 in **Everything** and 20 in a category tab. Apply it in the database query; Quick Search also cuts each provider's results to it.
- **Matching.** In **Everything** (`$context->deep` is false), match from the start of a few indexed columns. In a category tab (`deep` is true), match anywhere, in more columns.
- **Duplicates.** Results with the same URL, or the same action code, are shown once, from the provider that sorts first.

## Icons

A result can name one of the palette's icons: `orders`, `products`, `customers`, `content`, `settings`, `actions`, `navigation`, `record`. Any other value, or none, shows the icon of the result's category, or the record icon. The response never carries icon markup.

## JSON endpoints

The palette uses three endpoints. A script or an AI agent holding an admin session can call them in the same way. All three take `POST` with an `application/x-www-form-urlencoded` body and return JSON.

| Endpoint | Path |
| --- | --- |
| Search | `hyva_admin_config/quicksearch/index` |
| Favourites | `hyva_admin_config/quicksearch/pins` |
| Run an action | `hyva_admin_config/quicksearch/run` |

Append the path and `?isAjax=1` to the admin base URL, for example `https://example.com/admin/hyva_admin_config/quicksearch/index/?isAjax=1`. Send the admin session cookie and the admin's form key as `form_key`. The form key is the value of any `input[name="form_key"]` in an admin page. A secret key in the URL is not needed for `POST`.

Every response from these controllers has `"version": 1`. Within version 1, keys are only added, never removed or changed; ignore keys you don't know.

### Search

| Parameter | Meaning |
| --- | --- |
| `q` | Query, up to 120 characters of UTF-8. Leading and trailing spaces are ignored. Empty asks for suggestions. |
| `category` | `all` for **Everything**, or a category ID for one tab. Default: `all`. |
| `store` | Store view ID, or empty for **All store views**. It must be a store view the admin may access. |
| `form_key` | The admin's form key. |

```json
{
    "version": 1,
    "results": [
        {
            "title": "Order #000000123",
            "context": ["Veronica Costello", "Pending"],
            "category": "orders",
            "type": "Order",
            "provider": "orders",
            "pin": "orders|123",
            "url": "https://example.com/admin/sales/order/view/order_id/123/key/…/"
        },
        {
            "title": "Flush Magento Cache",
            "context": ["All store views"],
            "category": "actions",
            "type": "Action",
            "provider": "cache_actions",
            "pin": "cache_actions|flush_cache",
            "action": "flush_cache",
            "confirmation": "Flush Magento-generated cache for all store views?",
            "global": true
        }
    ],
    "partial": false
}
```

Each result has `title`, `context` (a list of strings, possibly empty), `category`, `type` and `provider`. It has `pin` when it can be a favourite and `icon` when the provider chose one. A destination has `url`, a signed admin URL to open in the same session. An action has `action` (the code for the run endpoint), `confirmation` (the text to show before running it) and `global`.

`partial` is `true` when a provider failed or the time limit was reached. The results are then incomplete.

An invalid query, category or store view returns HTTP 400 with `{"version": 1, "results": [], "partial": false}`.

### Favourites

| Parameter | Meaning |
| --- | --- |
| `pins[]` | Up to 12 references, each `providerCode|pinId`. Repeat the parameter for each. |
| `store` | As for search. |
| `form_key` | The admin's form key. |

The response is `{"version": 1, "results": [...]}` with current results in the search format. References the admin may no longer see, or that no longer exist, are left out. More than 12 references, a malformed reference or an invalid store view returns HTTP 400 with `{"version": 1, "results": []}`.

### Run an action

| Parameter | Meaning |
| --- | --- |
| `action` | Action code from a search result. |
| `store` | Store view ID, or empty. Send empty for an action whose result has `"global": true`. |
| `form_key` | The admin's form key. |

Run an action only after showing its `confirmation` to the person you act for. Every response is `{"version": 1, "message": "…"}`, with a translated message:

| Status | Meaning |
| --- | --- |
| 200 | The action ran. `message` says what it did. |
| 400 | Invalid action code or store view, or the action refused with a message. |
| 403 | The action does not exist or the admin may not run it. |
| 500 | The action failed. Details are in the server log. |

### Errors before the controller

Magento handles these before Quick Search runs, so they don't carry `version`:

- An invalid or missing form key returns `{"error": true, "message": "Invalid Form Key. Please refresh the page."}`.
- An expired or missing session, with `isAjax=1` in the URL, returns `{"ajaxExpired": 1, "ajaxRedirect": "<admin URL>"}`, or a redirect to the sign-in page. Sign in again.
- While Hyvä Admin is switched off, the paths are unknown and return Magento's 404 page.

Treat any response without `version` as one of these.

## Security model

- **Guarded route.** The `hyva_admin_config` front name is registered with `Hyva\AdminFoundation\Plugin\GuardRoutes`. While Hyvä Admin is switched off, Magento answers its URLs like any unknown admin URL.
- **Session and form key.** The endpoints accept only `POST` from a signed-in admin, with Magento's form key.
- **ACL per provider and action.** Each provider's `isAllowed()` decides whether it runs and whether its tab shows. Each action's `isAllowed()` decides whether its results appear, and is checked again before it runs. Each result URL leads to a Magento page that checks its own ACL.
- **Store restriction.** Adobe Commerce role scopes and Hyvä's advanced admin permissions reach every provider and action through `SearchContext`. Providers must filter store-owned data with them, and `CollectionSearch` returns nothing when it cannot.
- **Browser storage.** Favourites keep only `providerCode|pinId` references in local storage. Titles and URLs are fetched again on each opening, with the current permissions.
- **Read-only requests.** Search and Favourites release the session lock once the request is validated, so other admin requests don't wait for them. Anything written to the session after that point is dropped. Running an action keeps the lock.

## Planned

After the alpha, Quick Search is to get a token-authenticated Magento Web API route with the same request and response format, so integrations can call it without an admin browser session.
