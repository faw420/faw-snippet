# FAW Snippet REST API

API reference for the FAW Snippet administration API implemented by `Faw_Snippet_API`.

- **REST namespace:** `faw-snippet/v1`
- **Base URL:** `https://YOUR-SITE.example/wp-json/faw-snippet/v1`
- **Content type:** `application/json` for JSON request bodies
- **Authentication:** WordPress authentication
- **Required capability:** `manage_options`

This API manages snippet and component **database records and their relationships**. It does not create, read, update, or delete PHP, CSS, or JavaScript source files.

## Contents

1. [Authentication and permissions](#authentication-and-permissions)
2. [General request rules](#general-request-rules)
3. [Snippet endpoints](#snippet-endpoints)
4. [Component endpoints](#component-endpoints)
5. [Component membership endpoints](#component-membership-endpoints)
6. [Ordering endpoints](#ordering-endpoints)
7. [Response formats](#response-formats)
8. [Errors and HTTP status codes](#errors-and-http-status-codes)
9. [Implementation notes and limitations](#implementation-notes-and-limitations)

---

## Authentication and permissions

Every route uses the same permission callback:

```php
current_user_can('manage_options');
```

Only authenticated users who have the WordPress `manage_options` capability can use the API. On a typical WordPress installation, this is an administrator-level capability. Custom roles may also be granted it.

### Cookie authentication from the WordPress admin

When making requests from an authenticated WordPress admin page, send the REST nonce in the `X-WP-Nonce` header. WordPress validates the nonce as part of its cookie-authentication flow.

Example JavaScript using the WordPress-provided API settings:

```js
fetch('/wp-json/faw-snippet/v1/snippets', {
    method: 'GET',
    headers: {
        'X-WP-Nonce': window.wpApiSettings.nonce,
    },
    credentials: 'same-origin',
});
```

The nonce is not a replacement for the capability check. Both authentication and authorization are required.

For external clients, use a WordPress-supported authentication method appropriate to the environment, such as Application Passwords over HTTPS. Do not expose administrator credentials or nonces in public JavaScript.

---

## General request rules

### URL and methods

All paths below are relative to:

```text
/wp-json/faw-snippet/v1
```

For example:

```text
GET https://YOUR-SITE.example/wp-json/faw-snippet/v1/snippets
```

The API uses WordPress REST method groups:

- `READABLE`: `GET`
- `CREATABLE`: `POST`
- `EDITABLE`: WordPress editable methods (`POST`, `PUT`, and `PATCH`)
- `DELETABLE`: `DELETE`

### Request body

Write endpoints accept JSON or form-encoded request data. JSON is recommended. Send:

```http
Content-Type: application/json
```

Unknown request-body fields are rejected instead of silently ignored.

### Common list query parameters

`GET /snippets` and `GET /components` support:

| Parameter | Type | Default | Limits / behavior |
|---|---|---:|---|
| `page` | integer | `1` | Must be between 1 and 10,000. |
| `per_page` | integer | `20` | Must be between 1 and 100. |
| `search` | string | empty | Searches the record's name and slug; maximum 100 characters. |
| `enabled` | boolean / `0` / `1` | no filter | Accepted values: `true`, `false`, `1`, `0`. |

`GET /snippets` additionally supports:

| Parameter | Type | Description |
|---|---|---|
| `type` | integer | Filters by snippet type. Must be a supported type. |

Supported snippet types:

| Numeric value | Type |
|---:|---|
| `1` | PHP |
| `2` | CSS |
| `3` | JavaScript |
| `4` | Embedded PHP (`embed_php`) |

### Conditions

Snippet and component create/update requests accept a `conditions` field:

- `null` means no conditions are configured.
- An array/object-shaped JSON value is stored as the conditions configuration.
- The serialized value cannot exceed 32 KiB.
- Conditions are evaluated by FAW Snippet's condition system at runtime; this API stores and retrieves the configuration.

The API checks that `conditions` is `null` or an array and that it can be JSON-encoded. It does not fully validate every condition rule against the condition validator at request time. Use condition rules supported by the installed FAW Snippet version.

---

## Snippet endpoints

### List snippets

```http
GET /snippets
```

Returns a paginated list of snippets.

**Query parameters:** `page`, `per_page`, `search`, `type`, `enabled`.

Example:

```http
GET /snippets?page=1&per_page=20&type=3&enabled=true&search=header
```

Successful response (`200`):

```json
{
  "items": [
    {
      "id": 12,
      "name": "Header Script",
      "slug": "header-script",
      "type": 3,
      "enabled": true,
      "conditions": null,
      "created_at": "2026-12-16 10:00:00",
      "updated_at": "2026-12-16 10:00:00"
    }
  ],
  "total": 1,
  "page": 1,
  "per_page": 20,
  "total_pages": 1
}
```

The example values are illustrative. `conditions` can contain the saved conditions array instead of `null`.

### Create a snippet

```http
POST /snippets
```

Required fields: `name`, `slug`.

| Field | Type | Required | Default | Description |
|---|---|---:|---|---|
| `name` | string | Yes | — | Display name; maximum 255 characters. |
| `slug` | string | Yes | — | Source-file identifier; sanitized using WordPress `sanitize_title()`; maximum 191 characters after sanitization. |
| `type` | integer | No | `1` | Snippet type: PHP `1`, CSS `2`, JS `3`, embedded PHP `4`. |
| `enabled` | boolean / `0` / `1` | No | `true` | Whether the snippet is eligible for standalone activation. |
| `conditions` | array/object or `null` | No | `null` | Runtime activation conditions. Maximum 32 KiB when encoded. |

Example:

```json
{
  "name": "Header Script",
  "slug": "header-script",
  "type": 3,
  "enabled": true,
  "conditions": null
}
```

Successful response (`201`):

```json
{
  "snippet": {
    "id": 12,
    "name": "Header Script",
    "slug": "header-script",
    "type": 3,
    "enabled": true,
    "conditions": null,
    "created_at": "2026-12-16 10:00:00",
    "updated_at": "2026-12-16 10:00:00"
  }
}
```

**Important:** this creates only the snippet's database record. It does not create its PHP, CSS, or JavaScript source file.

### Get one snippet

```http
GET /snippets/{snippet_id}
```

Example:

```http
GET /snippets/12
```

Successful response (`200`):

```json
{
  "snippet": {
    "id": 12,
    "name": "Header Script",
    "slug": "header-script",
    "type": 3,
    "enabled": true,
    "conditions": null,
    "created_at": "2026-12-16 10:00:00",
    "updated_at": "2026-12-16 10:00:00"
  }
}
```

Returns `404` if the snippet does not exist.

### Update a snippet

```http
PATCH /snippets/{snippet_id}
```

Accepted fields (all optional, but at least one must be supplied):

| Field | Type | Description |
|---|---|---|
| `name` | string | New display name; maximum 255 characters. |
| `enabled` | boolean / `0` / `1` | New standalone-enabled value. |
| `conditions` | array/object or `null` | Replace the saved conditions. Use `null` to clear them. |

Example:

```json
{
  "name": "Main Header Script",
  "enabled": false
}
```

Successful response (`200`) returns the updated snippet in a `snippet` property.

**`slug` and `type` cannot be changed through this endpoint.** They are used to identify the snippet's source file. Changing either requires coordinated source-file handling, which is not currently implemented by this API.

### Delete a snippet

```http
DELETE /snippets/{snippet_id}
```

Example:

```http
DELETE /snippets/12
```

Successful response (`200`):

```json
{
  "deleted": true,
  "snippet_id": 12
}
```

The repository deletes the snippet database record and all of its component-membership rows. Component records are preserved. The source file is **not** deleted.

---

## Component endpoints

### List components

```http
GET /components
```

Supports the common query parameters: `page`, `per_page`, `search`, and `enabled`. There is no `type` filter for components.

Example:

```http
GET /components?page=1&per_page=20&search=global&enabled=true
```

Successful response (`200`):

```json
{
  "items": [
    {
      "id": 4,
      "name": "Global Assets",
      "slug": "global-assets",
      "enabled": true,
      "conditions": null,
      "position": 1000,
      "snippet_count": 3,
      "created_at": "2026-12-16 10:00:00",
      "updated_at": "2026-12-16 10:00:00"
    }
  ],
  "total": 1,
  "page": 1,
  "per_page": 20,
  "total_pages": 1
}
```

`snippet_count` is the number of membership rows assigned to the component.

### Create a component

```http
POST /components
```

Required fields: `name`, `slug`.

| Field | Type | Required | Default | Description |
|---|---|---:|---|---|
| `name` | string | Yes | — | Display name; maximum 255 characters. |
| `slug` | string | Yes | — | Unique component identifier; sanitized using `sanitize_title()`; maximum 191 characters after sanitization. |
| `enabled` | boolean / `0` / `1` | No | `true` | Whether the component can activate its members. |
| `conditions` | array/object or `null` | No | `null` | Runtime component activation conditions; maximum 32 KiB when encoded. |

Example:

```json
{
  "name": "Global Assets",
  "slug": "global-assets",
  "enabled": true,
  "conditions": null
}
```

The component is appended after the existing last component. Its `position` is assigned by the repository; clients cannot directly set it through this endpoint.

Successful response (`201`) returns the newly created component in a `component` property.

### Get one component

```http
GET /components/{component_id}
```

Example:

```http
GET /components/4
```

Successful response (`200`):

```json
{
  "component": {
    "id": 4,
    "name": "Global Assets",
    "slug": "global-assets",
    "enabled": true,
    "conditions": null,
    "position": 1000,
    "snippet_count": 3,
    "created_at": "2026-12-16 10:00:00",
    "updated_at": "2026-12-16 10:00:00"
  }
}
```

Returns `404` if the component does not exist.

### Update a component

```http
PATCH /components/{component_id}
```

Accepted fields (all optional, but at least one must be supplied):

| Field | Type | Description |
|---|---|---|
| `name` | string | New display name. |
| `slug` | string | New component slug. |
| `enabled` | boolean / `0` / `1` | New enabled state. |
| `conditions` | array/object or `null` | Replace the component's conditions; `null` clears them. |

Example:

```json
{
  "name": "Frontend Global Assets",
  "enabled": true
}
```

Successful response (`200`) returns the updated component in a `component` property.

Component priority cannot be changed through this endpoint. Use the component ordering endpoints instead.

### Delete a component

```http
DELETE /components/{component_id}
```

Example:

```http
DELETE /components/4
```

Successful response (`200`):

```json
{
  "deleted": true,
  "component_id": 4
}
```

The component and its membership rows are deleted. The snippets that belonged to it are preserved.

---

## Component membership endpoints

A snippet may belong to more than one component. Membership operations change the relationship between a snippet and a component; they do not create or delete the snippet record itself.

### Get a component's snippets

```http
GET /components/{component_id}/snippets
```

Example:

```http
GET /components/4/snippets
```

Successful response (`200`):

```json
{
  "component_id": 4,
  "snippets": {
    "php": [],
    "js": [
      {
        "id": 12,
        "name": "Header Script",
        "slug": "header-script",
        "position": 1000
      }
    ],
    "css": [],
    "embed_php": []
  }
}
```

Snippets are grouped by type. Each type's list is ordered by its stored membership position. An existing empty component returns all four buckets as empty arrays. This endpoint is not paginated.

### Add a snippet to a component

```http
POST /components/{component_id}/snippets
```

Request body:

```json
{
  "snippet_id": 12
}
```

Successful response (`201`):

```json
{
  "added": true,
  "component_id": 4,
  "snippet_id": 12
}
```

The repository appends the snippet to the end of the sequence for its snippet type within that component. A snippet can also belong to other components. Adding the same snippet to the same component twice is rejected.

### Remove a snippet from a component

```http
DELETE /components/{component_id}/snippets/{snippet_id}
```

Example:

```http
DELETE /components/4/snippets/12
```

Successful response (`200`):

```json
{
  "removed": true,
  "component_id": 4,
  "snippet_id": 12
}
```

This removes only the membership row. The snippet record, its source file, and any memberships in other components are preserved.

---

## Ordering endpoints

All ordering indexes are **zero-based**: `0` means the first position. Ordering is persisted by the repositories using the database `position` columns.

### Move one snippet within a component

```http
POST /components/{component_id}/snippets/{snippet_id}/move
```

Request body:

```json
{
  "index": 0
}
```

Successful response (`200`):

```json
{
  "moved": true,
  "component_id": 4,
  "snippet_id": 12,
  "index": 0
}
```

A snippet can only be moved within its existing component membership and within the sequence for its own snippet type. It cannot be moved across snippet types by this endpoint.

### Reorder all snippets of one type in a component

```http
PUT /components/{component_id}/snippets/order
```

Request body:

```json
{
  "type": 3,
  "snippet_ids": [12, 8, 15]
}
```

Successful response (`200`):

```json
{
  "reordered": true,
  "component_id": 4,
  "type": 3,
  "snippet_ids": [12, 8, 15]
}
```

The submitted array must contain **every current member of that component and type exactly once**. Partial ordering is rejected. Duplicate IDs are rejected. The API accepts up to 1,000 IDs in an ordering array.

### Move one component

```http
POST /components/{component_id}/move
```

Request body:

```json
{
  "index": 0
}
```

Successful response (`200`):

```json
{
  "moved": true,
  "component_id": 4,
  "index": 0
}
```

The index is the component's overall priority position. `0` is the highest-priority component.

### Reorder all components

```http
PUT /components/order
```

Request body:

```json
{
  "component_ids": [4, 2, 7]
}
```

Successful response (`200`):

```json
{
  "reordered": true,
  "component_ids": [4, 2, 7]
}
```

The array must contain every existing component ID exactly once. Partial lists, unknown IDs, and duplicate IDs are rejected. The API accepts up to 1,000 IDs in this array.

---

## Response formats

### Successful responses

Successful results are returned as JSON. List responses use this pagination structure:

```json
{
  "items": [],
  "total": 0,
  "page": 1,
  "per_page": 20,
  "total_pages": 0
}
```

Single-record endpoints wrap the record in a `snippet` or `component` property. Membership and ordering endpoints return operation details such as `added`, `removed`, `moved`, or `reordered`.

Successful responses set these headers:

```http
Cache-Control: private, no-store, max-age=0
X-Content-Type-Options: nosniff
```

### Error responses

Errors follow the WordPress REST API error format. Example:

```json
{
  "code": "faw_snippet_not_found",
  "message": "Snippet does not exist.",
  "data": {
    "status": 404
  }
}
```

---

## Errors and HTTP status codes

The API maps repository and validation errors to HTTP statuses. Common statuses are:

| Status | Meaning | Examples |
|---:|---|---|
| `200` | Request succeeded | Read, update, delete, remove, move, or reorder succeeded. |
| `201` | Resource or membership created | Snippet created, component created, snippet added to component. |
| `400` | Invalid request | Invalid type, malformed body, unknown field, missing field, invalid index, incomplete ordering list. |
| `401` | Authentication required | No valid WordPress authentication. |
| `403` | Not authorized | Authenticated user lacks `manage_options`. |
| `404` | Resource not found | Unknown snippet/component or missing membership. |
| `409` | Conflict | Duplicate membership or duplicate/used slug. |
| `500` | Server/database failure | Database query, insert, update, delete, or transaction failure. |

Typical validation error codes include:

- `faw_invalid_page`
- `faw_invalid_per_page`
- `faw_invalid_search`
- `faw_search_too_long`
- `faw_invalid_snippet_type`
- `faw_invalid_enabled_parameter`
- `faw_unknown_request_fields`
- `faw_missing_request_field`
- `faw_invalid_conditions`
- `faw_conditions_too_large`
- `faw_invalid_snippet_id`
- `faw_invalid_component_id`
- `faw_incomplete_snippet_order`
- `faw_incomplete_component_order`
- `faw_snippet_already_in_component`

The exact error code and message depend on the failing repository operation. Database internals should not be exposed to API clients.

---

## Implementation notes and limitations

### Source files are not managed by this API

The current API manages snippet metadata and component membership only. It does not:

- Create a PHP, CSS, or JavaScript source file when a snippet is created.
- Read or return source-code contents.
- Update source-code contents.
- Rename/move a source file when a slug or type changes.
- Delete a source file when a snippet is deleted.

Snippet `slug` and `type` are immutable through the snippet update endpoint because they affect source-file lookup. Source-file operations should be implemented as a separate layer using `Faw_File_Manager` and coordinated with database updates.

### Deletion behavior

| Operation | Database records removed | Preserved records |
|---|---|---|
| Delete snippet | Snippet row and all its membership rows | Components and source file |
| Delete component | Component row and its membership rows | Snippet rows and source files |
| Remove snippet from component | One membership row | Snippet, component, other memberships, source file |

### Ordering behavior

- Snippet ordering is independent for each snippet type inside each component.
- Component ordering controls overall component priority.
- Reorder endpoints require a complete ordering, not a partial update.
- The repository uses transaction and row-locking logic for order/membership writes. The database tables should use InnoDB for transaction and row-lock support.
- The schema must include `position` columns on both the components table and the snippet-dependencies table.

### Loading and initialization

The API file expects `FAW_SNIPPET_PATH`, `Faw_Snippet_Types`, and `Faw_Database_Schema` to be available. It loads the shared database manager and the repositories from the preferred `includes/repositories/` directory, with a fallback to the earlier `includes/storage/` directory.

Load and initialize the API once from the plugin bootstrap:

```php
require_once FAW_SNIPPET_PATH . 'includes/class-faw-snippet-api.php';

Faw_Snippet_API::init();
```

Ensure the schema and snippet-type classes are loaded before the API file is included.

### Current endpoint inventory

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/snippets` | List snippets |
| `POST` | `/snippets` | Create snippet |
| `GET` | `/snippets/{snippet_id}` | Get snippet |
| `POST`, `PUT`, `PATCH` | `/snippets/{snippet_id}` | Update snippet |
| `DELETE` | `/snippets/{snippet_id}` | Delete snippet |
| `GET` | `/components` | List components |
| `POST` | `/components` | Create component |
| `GET` | `/components/{component_id}` | Get component |
| `POST`, `PUT`, `PATCH` | `/components/{component_id}` | Update component |
| `DELETE` | `/components/{component_id}` | Delete component |
| `GET` | `/components/{component_id}/snippets` | List component members |
| `POST` | `/components/{component_id}/snippets` | Add snippet membership |
| `DELETE` | `/components/{component_id}/snippets/{snippet_id}` | Remove snippet membership |
| `POST` | `/components/{component_id}/snippets/{snippet_id}/move` | Move snippet in component |
| `PUT`, `POST`, `PATCH` | `/components/{component_id}/snippets/order` | Reorder snippets of a type |
| `POST` | `/components/{component_id}/move` | Move component priority |
| `PUT`, `POST`, `PATCH` | `/components/order` | Reorder all components |

---

*This document describes the routes and behavior in the current `Faw_Snippet_API` implementation. Update it when route names, validation rules, repository behavior, or response formats change.*
