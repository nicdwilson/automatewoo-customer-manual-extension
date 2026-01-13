# AutomateWoo Customer Manual Extension

This extension adds customer data type support for manual workflow runs in AutomateWoo, working around the limitation that `QueryLoader` is hardcoded to only support 'order' and 'subscription' data types.

## The Problem

The `QueryLoader` class in AutomateWoo is:
- Marked as `final` (cannot be extended)
- Has a hardcoded `switch` statement with only two cases: 'order' and 'subscription'
- Has no filters or hooks to extend it

## The Solution

This extension uses a **REST API interception approach**:

1. **Adds the CustomerManual trigger** via the `automatewoo/triggers` filter
2. **Intercepts REST API requests** before they reach `QueryLoader::load()`
3. **Handles customer queries** with a custom implementation
4. **Falls back to original QueryLoader** for other data types

## How It Works

### 1. Trigger Registration
Uses the existing `automatewoo/triggers` filter to add the `CustomerManual` trigger:
```php
add_filter( 'automatewoo/triggers', [ __CLASS__, 'add_customer_manual_trigger' ] );
```

### 2. REST API Interception
Intercepts REST API requests using the `rest_pre_dispatch` filter:
```php
add_filter( 'rest_pre_dispatch', [ __CLASS__, 'handle_customer_queries' ], 5, 3 );
```

When a request is for a customer data type workflow, it:
- Detects the workflow uses customer data type
- Routes to custom handler methods
- Bypasses `QueryLoader` entirely for customer queries

### 3. Custom Query Implementation
Implements:
- `AW_Extended_QueryLoader`: Wrapper that handles customer type
- `AW_Customer_Query`: Query class extending `AbstractQuery`
- `AW_Customer_DatastoreType`: Datastore implementation for customers

## Files Structure

```
automatewoo-customer-manual-extension/
├── automatewoo-customer-manual-extension.php (main plugin file)
├── includes/
│   └── Triggers/
│       └── CustomerManual.php (customer manual trigger)
└── README.md
```

## Implementation Notes

### What's Complete
- ✅ Trigger registration via filter
- ✅ REST API interception
- ✅ Basic query structure
- ✅ Handler methods for quick filter data and find matches

### What Needs Implementation
- ⚠️ **Clause mapping**: The `apply_clauses_to_query()` method needs to map rule clauses to `Customer_Query` methods
- ⚠️ **Rule compatibility**: Ensure customer-related rules work with the quick filter system
- ⚠️ **Testing**: Full testing with various rule combinations

## Alternative Approaches Considered

1. **Monkey Patching**: Override `QueryLoader` class (not possible with `final`)
2. **Namespace Aliasing**: Create namespace alias (complex, fragile)
3. **Exception Handling**: Catch exceptions and handle (too late in the flow)
4. **REST API Override**: ✅ **Chosen approach** - Clean, maintainable, uses WordPress hooks

## Usage

1. Install the extension as a WordPress plugin
2. Create a manual workflow in AutomateWoo
3. Select "Manual - Customers" as the trigger
4. Configure rules and actions as needed
5. Run manually from the workflow interface

## Limitations

- Requires understanding of AutomateWoo's clause system for full rule support
- May need updates if AutomateWoo changes REST API structure
- Customer edit URLs may need customization based on your setup

## Future Improvements

If AutomateWoo adds a filter to `QueryLoader`, this extension could be simplified to:

```php
add_filter( 'automatewoo/query_loader/load', function( $query, $rule_data, $data_type ) {
    if ( $data_type === 'customer' ) {
        return new AW_Customer_Query( $clauses );
    }
    return $query;
}, 10, 3 );
```

Until then, the REST API interception approach is the cleanest workaround.
