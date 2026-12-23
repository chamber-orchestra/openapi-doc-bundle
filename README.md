# OpenAPI ADR Bundle

Symfony bundle that **auto-generates OpenAPI 3.0.1 documentation** for applications built on the [Action-Domain-Responder](https://en.wikipedia.org/wiki/Action%E2%80%93domain%E2%80%93responder) (ADR) pattern. Works by scanning PHP source files for action classes annotated with `#[Operation]` and `#[Route]` attributes — no YAML configuration required.

## 8.2.5 — FormBundle DTO contracts

Generate request and filter schemas for FormBundle 8.2.5. Strict input DTOs reject extra fields, including nested fields. Keyed filters with defaults can be omitted. The schema describes trimmed NotBlank input and JSON transport errors, including the 422 problem response.

Use class-level `#[Operation]` and `#[Route]` with annotated `__invoke()` arguments. Explicit and shared error responses retain priority.

[Changes since v8.2.4](https://github.com/chamber-orchestra/openapi-doc-bundle/compare/v8.2.4...v8.2.5)

## Features

- Zero-config documentation generation from PHP attributes
- Automatic schema inference from Symfony Form types (including validation constraints → OpenAPI constraints)
- Automatic schema inference from View classes (`ViewInterface`, `IterableView`)
- Automatic schema inference from plain DTO classes
- Opt-in Symfony JsonSchema inference for serializer-aware DTO input/output contracts
- Mapped controller bodies, query strings, headers and rate limits from Symfony attributes
- BackedEnum properties → `enum` values in schemas
- `Uuid`/`Ulid` → `{ type: string, format: uuid }`
- `DateTime`/`DateTimeImmutable` → `{ type: string, format: date-time }`
- GET/DELETE/HEAD requests: form fields automatically expanded as query parameters
- Recursive schema detection (cycle guard)
- Security via `#[IsGranted]` — no extra annotation needed
- OpenAPI specification extensions (`x-*` keys) on request/response schemas via `#[Extension]`

## Requirements

- PHP 8.5+
- Symfony 8.x
- `chamber-orchestra/view-bundle`

## Installation

```bash
composer require chamber-orchestra/openapi-doc-bundle
```

Register the bundle in `config/bundles.php`:

```php
return [
    // ...
    ChamberOrchestra\OpenApiDocBundle\OpenApiDocBundle::class => ['all' => true],
];
```

## Configuration

### Symfony JsonSchema DTOs (opt-in)

Existing DTO, Form and View parsers retain their behavior. Add the bundle's
`#[JsonSchema]` attribute to a **plain DTO** to generate its schema with Symfony's
serializer, PropertyInfo/TypeInfo and Validator metadata. This enables
`#[SerializedName]`, `#[Ignore]`, serializer groups, readable/writable properties,
PHPDoc collection element types, validator constraints and recursive DTO references.
The opt-in covers the ordinary DTO graph reachable from that root; nested DTOs do
not each need the attribute. Forms and Views, including ones nested inside an
opted-in DTO, continue through the existing specialized parsers.

Symfony 8.2's FrameworkBundle loads JsonSchemaBundle automatically when the
installed package is available. Enable the metadata services in the application:

```yaml
# config/packages/framework.yaml
framework:
    serializer: { enabled: true }
    property_info: { enabled: true }
    validation: { enabled: true }
    form: { enabled: true }
```

A custom kernel without FrameworkBundle must register
`Symfony\Component\JsonSchema\JsonSchemaBundle` and its required services, or
provide `json_schema.generator` implementing `SchemaGeneratorInterface`.
Missing generators fail with an explanatory exception when an opted-in DTO is used.

```php
use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[JsonSchema(inputGroups: ['write'], outputGroups: ['read'], validationGroups: ['create'])]
final class BookDto
{
    #[Groups(['write', 'read'])]
    #[SerializedName('book_title')]
    #[Assert\NotBlank(groups: ['create'])]
    #[Assert\Length(min: 3, max: 80, groups: ['create'])]
    #[Property(attr: ['description' => 'Book title'])]
    public string $title;

    #[Groups(['read'])]
    public int $id = 0;
}

#[Operation(request: BookDto::class, responses: [201 => BookDto::class])]
// Add #[Route(...)] and the usual __invoke() implementation.
final class CreateBookAction { /* ... */ }
```

Requests use `Direction::Input`; responses and pagination metadata use
`Direction::Output`. Their definitions are kept separate, including when one DTO
is used for both roles in one document. An uninitialized property is not made
required solely because its PHP type is non-nullable: requiredness follows
Symfony's constructor, initialization, access and validation metadata. Nullable
values remain distinct from absent properties. Review the changed wire contract
when opting in, especially getters, private fields exposed through accessors and
serializer groups; this attribute changes documentation, not runtime serialization.

`#[Operation(requestGroups: [...], responseGroups: [...])]` overrides the DTO's
serializer groups for that endpoint. `null` uses the DTO defaults; `[]` selects all
attributes. The response override also applies to inferred `__invoke()` responses
and custom pagination metadata. Match these groups and `validationGroups` to the
application's actual serializer/validator configuration. Dynamic validation groups
and context-dependent custom normalizers require application-specific schema
extensions; their behavior cannot be inferred from PHP types alone.

The existing `#[Property]` and `#[Extension]` attributes are supported. Property
`attr` supplies additional keywords without overwriting inferred types or validator
constraints; an explicit `required` flag overrides inferred requiredness for
opted-in DTOs. Symfony's `#[JsonSchemaConstraint]` remains available for overriding
schema keywords. No changes are made to unrelated users of Symfony's native
`SchemaGeneratorInterface`: this bundle's extensions run only in its DTO pipeline.

Definitions are generated with `Dialect::openApi30()` and merged into
`components.schemas` without flattening recursive references. OpenAPI 3.0 null
alternatives, reference annotations and empty `{}` schemas are preserved in JSON
and generated YAML. Different DTO directions/groups get different component names;
generated-versus-legacy collisions fail instead of silently discarding a schema.
Explicit schemas in `proto.yaml` retain the existing override priority, so avoid
reusing a generated name unless an override is intended.

GET/DELETE/HEAD requests expand the input DTO's properties into query parameters,
preserving their schemas and required flags. Definitions remain available for
recursive properties and other operations using the same DTO. A custom resolver
that produces a scalar or composed root cannot be expanded automatically; document
that endpoint with explicit `queryParameters` and omit `request`.

Form query parameters also retain the schema of each field, including collection
items, nested properties, enum choices and validation constraints. Optional
fields that allow null use an explicit null alternative for references and
include null in nullable enums.

The integration uses the application's real Symfony schema generator, so tagged
class resolvers, property providers/enrichers and definition processors remain
available. The component is experimental in Symfony 8.2; this integration is tested
with JsonSchema 8.2.2. See the [Symfony JsonSchema announcement](https://symfony.com/blog/new-in-symfony-8-2-jsonschema-component).

```bash
composer test
vendor/bin/phpunit --do-not-cache-result tests/Integrational/JsonSchemaIntegrationTest.php tests/Unit/JsonSchema
```

### Symfony controller arguments and rate limits

A Symfony HTTP mapping on a documented action opts the corresponding input into
schema generation. Plain service arguments and unannotated parameters are skipped.
In custom kernels without a schema generator, implicit DTO inference is skipped.
An explicit `#[JsonSchema]` DTO still requires the generator.

```php
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books', methods: ['POST'])]
#[Operation(responses: [201 => BookView::class])]
#[RateLimit('book_writes', exposeHeaders: true)]
final class AddBook
{
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')] CreateBook $input,
        #[MapRequestHeader('X-Trace-Id')] string $traceId,
        #[MapQueryString(key: 'filter')] ?BookFilter $filter = null,
    ): BookView {
        // ...
    }
}
```

- A mapped DTO body uses Symfony JsonSchema in the input direction. An array
  argument with `#[MapRequestPayload(type: BookInput::class)]` describes a list.
  `acceptFormat` uses Symfony's MIME types. Set `requestContentType` explicitly
  for custom formats. JSON remains the default when no format is declared.
- A mapped query DTO expands into query parameters on any HTTP method. With
  `key`, it becomes a `deepObject` parameter such as `filter[author]=Ada`.
  Static serializer groups, ignored attributes and validation groups are used.
  Generation never executes dynamic group callbacks.
- A mapped header follows Symfony's naming and optionality rules. Only mapped
  string headers are passed to `generateForParameters()`. Header defaults are
  omitted. OpenAPI reserves `Authorization`, `Content-Type` and `Accept`, so
  the bundle skips these header parameters.
- Explicit `#[Operation]` request schemas, groups, content types, matching
  query/header parameters and response codes take precedence. With both a body
  and a query DTO, request groups apply to the body and the query keeps its own
  serialization context. The mapped
  `validationFailedStatusCode` controls validation responses. Shared responses
  named `BadRequestError`, `NotFoundError` and `ValidationError` are reused
  for 400, 404 and 422 when available.
- A class or method `#[RateLimit]` documents a possible 429 response for
  matching methods. A constant `if: false` disables it. Runtime expressions
  are never evaluated. The generated 429 includes `Retry-After`, and
  `exposeHeaders: true` adds optional `X-RateLimit-*` headers to inline responses.
  If you supply `TooManyRequestsError` in `proto.yaml` or reference a shared
  response explicitly, define the headers there. Runtime-only limits installed
  by listeners require explicit documentation.

### FormBundle API input DTOs

When the optional FormBundle provides `ApiPayload` and `ApiQuery`, put
`#[Operation]` and `#[Route]` on the action class and annotate the arguments of
`__invoke()`. The scanner discovers invokable classes. A route on an ordinary
controller method alone is outside this convention. Keep each class in its own
autoloadable file. The example assumes the response is wrapped in `data`.

```php
use ChamberOrchestra\FormBundle\Attribute\ApiPayload;
use ChamberOrchestra\FormBundle\Attribute\ApiQuery;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [200 => ProductResult::class])]
#[Route('/products/search', methods: ['POST'])]
final class SearchProducts
{
    public function __invoke(
        #[ApiPayload] SearchCriteria $criteria,
        #[ApiQuery(key: 'filter')] ProductFilter $filter,
        ProductSearch $search,
    ): JsonResponse {
        return new JsonResponse(['data' => $search->find($criteria, $filter)]);
    }
}
```

- `ApiPayload` requires a JSON object, including when the PHP argument allows
  null. Keep the inferred request schema to get strict nested objects with
  `additionalProperties: false`. An explicit Operation request overrides it.
- `ApiQuery` expands to individual parameters. A key such as `filter` produces
  one `deepObject` parameter for `?filter[page]=2`. Filters whose fields all
  have defaults can be omitted. Use a key to keep unrelated parameters outside
  the DTO. OpenAPI 3.0 cannot forbid extra top-level query parameter names.
- Both attributes describe a 422 `application/problem+json` response with a
  `violations` list. JSON bodies also document 400, 413 and 415. A keyed query
  can return 400 for malformed JSON. Explicit operation responses win over
  shared `BadRequestError`, `PayloadTooLargeError`, `UnsupportedMediaTypeError`
  and `ValidationError` responses, which win over the built-in defaults.
- With Symfony Validator enabled, `NotBlank(normalizer: 'trim')` on a string
  rejects whitespace-only input in the generated schema. This constraint
  checks the value without transforming the DTO. Arbitrary PHP callbacks
  cannot be fully represented in OpenAPI.

### proto.yaml

Create a `proto.yaml` file in your project root. This file is merged into the final output and **must contain `securitySchemes`** for security annotations to appear in the generated documentation:

```yaml
# proto.yaml
components:
    securitySchemes:
        BearerAuth:
            type: http
            scheme: bearer
            bearerFormat: JWT

    # Shared response references (used as string refs in #[Operation])
    responses:
        Unauthorized:
            description: Unauthorized
        NotFound:
            description: Not found
        Forbidden:
            description: Forbidden

    # Additional schemas not generated from code
    schemas:
        Error:
            type: object
            properties:
                message:
                    type: string
```

> **Note:** `#[IsGranted]` (on the class or on `__invoke()`) requires at least one `securitySchemes` entry in proto.yaml. Without it generation fails with a `LogicException` instead of publishing a protected operation as public.

### Upgrade notes (audit fixes)

- **Breaking:** a protected operation with no `components.securitySchemes` in proto.yaml now fails (was: silently `security: []`). Add a scheme to proto.yaml.
- **Breaking:** two different classes with the same short name now throw `ShortNameCollisionException` (was: the first schema silently won). Rename one class.
- `ObjectParser` (request/plain DTO schemas) now publishes only public, non-static properties; private/protected/static fields are no longer emitted.
- An explicit status key, e.g. `#[Operation(responses: [201 => View::class])]`, is now emitted as `201` instead of the view's own status.
- `Component::$parent` is no longer written (components are shared per class); nothing in the bundle read it.
- `ClassParser::extractClass()` has an optional `$source` argument. No cache or DB migration is needed.

## Usage

### 1. Annotate action classes

Each invokable action class needs `#[Route]` and `#[Operation]`:

```php
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/users/{id}', methods: ['GET'])]
#[IsGranted('ROLE_USER')]
#[Operation(
    description: 'Get a user by ID',
    responses: [UserView::class],
)]
class GetUserAction
{
    public function __invoke(): UserView
    {
        // ...
    }
}
```

### 2. POST/PUT/PATCH — request body from a Form

```php
#[Route('/users', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
#[Operation(
    description: 'Create a new user',
    request: CreateUserForm::class,
    responses: [UserView::class],
)]
class CreateUserAction
{
    public function __invoke(): UserView { /* ... */ }
}
```

The form fields are read at generation time and become the `requestBody` schema. Symfony validation constraints are mapped to OpenAPI constraints:

| Constraint | OpenAPI |
|---|---|
| `NotBlank` | `required: [field]` at schema level |
| `Length(min, max)` | `minLength`, `maxLength` |
| `Range(min, max)` | `minimum`, `maximum` |
| `Positive` | `minimum: 1` |
| `GreaterThanOrEqual(n)` | `minimum: n` |
| `Count(min, max)` | `minItems`, `maxItems` (array fields) |
| `Email` | `format: email` |
| `Url` | `format: uri` |
| `ChoiceType(choices)` | `enum` values |

#### Form example

```php
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

class CreateUserForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 2, max: 100),
                ],
            ])
            ->add('email', EmailType::class, [
                'constraints' => [new Assert\NotBlank(), new Assert\Email()],
            ])
            ->add('age', IntegerType::class, [
                'required' => false,
                'constraints' => [new Assert\Range(min: 18, max: 120)],
            ])
            ->add('role', ChoiceType::class, [
                'choices' => ['User' => 'user', 'Admin' => 'admin', 'Moderator' => 'moderator'],
                'constraints' => [new Assert\NotBlank()],
            ]);
    }
}
```

This generates the following OpenAPI schema:

```yaml
CreateUserForm:
    type: object
    required: [name, email, role]
    properties:
        name:
            type: string
            minLength: 2
            maxLength: 100
        email:
            type: string
            format: email
        age:
            type: integer
            minimum: 18
            maximum: 120
        role:
            type: string
            enum: [user, admin, moderator]
```

#### Nested form (sub-form as object)

```php
class AddressForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('street', TextType::class, ['constraints' => [new Assert\NotBlank()]])
            ->add('city', TextType::class, ['constraints' => [new Assert\NotBlank()]])
            ->add('zip', TextType::class);
    }
}

class CreateOrderForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['constraints' => [new Assert\NotBlank()]])
            ->add('address', AddressForm::class);  // nested form → $ref
    }
}
```

Generated schema:

```yaml
CreateOrderForm:
    type: object
    required: [title]
    properties:
        title:
            type: string
        address:
            $ref: '#/components/schemas/AddressForm'

AddressForm:
    type: object
    required: [street, city]
    properties:
        street:
            type: string
        city:
            type: string
        zip:
            type: string
```

#### Collection of sub-forms

```php
use Symfony\Component\Form\Extension\Core\Type\CollectionType;

class CreateInvoiceForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('number', TextType::class, ['constraints' => [new Assert\NotBlank()]])
            ->add('lines', CollectionType::class, [
                'entry_type' => InvoiceLineForm::class,
                'constraints' => [new Assert\Count(min: 1)],
            ]);
    }
}
```

Generated schema:

```yaml
CreateInvoiceForm:
    type: object
    required: [number]
    properties:
        number:
            type: string
        lines:
            type: array
            minItems: 1
            items:
                $ref: '#/components/schemas/InvoiceLineForm'
```

### 3. GET — form fields become query parameters

GET/DELETE/HEAD actions automatically expand form fields into query parameters instead of a request body:

```php
#[Route('/users', methods: ['GET'])]
#[IsGranted('ROLE_USER')]
#[Operation(
    description: 'Search users',
    request: SearchUsersForm::class,
    responses: [UserListView::class],
)]
class SearchUsersAction
{
    public function __invoke(): UserListView { /* ... */ }
}
```

```php
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

class SearchUsersForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('query', TextType::class, ['required' => false])
            ->add('role', ChoiceType::class, [
                'required' => false,
                'choices'  => ['User' => 'user', 'Admin' => 'admin'],
            ])
            ->add('page', IntegerType::class, ['required' => false]);
    }
}
```

Each field becomes an individual query parameter:

```yaml
parameters:
    - name: query
      in: query
      schema:
          type: string
    - name: role
      in: query
      schema:
          type: string
          enum: [user, admin]
    - name: page
      in: query
      schema:
          type: integer
```

### 4. Multiple responses (including shared references from proto.yaml)

```php
#[Operation(
    description: 'Update user',
    request: UpdateUserForm::class,
    responses: [
        UserView::class,           // Described as a component schema
        '404' => 'NotFound',       // String ref → #/components/responses/NotFound
        '403' => 'Forbidden',      // String ref → #/components/responses/Forbidden
    ],
)]
```

### 5. Custom security

Override security for a specific operation (e.g., API key instead of the default Bearer):

```php
#[Operation(
    description: 'Webhook endpoint',
    security: ['ApiKeyAuth' => []],
)]
```

Disable security for a public endpoint:

```php
#[Operation(
    description: 'Public endpoint',
    security: [],
)]
```

### 6. Annotating DTO properties

Use `#[Property]` to mark a property as required or add arbitrary OpenAPI attributes:

```php
use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;

class UserView
{
    public Uuid $id;
    public string $name;

    #[Property(required: true, attr: ['example' => 'user@example.com'])]
    public ?string $email = null;  // nullable but explicitly required

    #[Property(attr: ['minLength' => 3, 'maxLength' => 50])]
    public string $username;
}
```

### 7. Iterable views (lists)

Use `#[Type]` from `chamber-orchestra/view-bundle` to specify the item type:

```php
use ChamberOrchestra\ViewBundle\Attribute\Type;
use ChamberOrchestra\ViewBundle\View\IterableView;

class UserListView extends IterableView
{
    #[Type(UserView::class)]
    protected array $entries = [];
}
```

Generates:

```yaml
UserListView:
    type: array
    items:
        $ref: '#/components/schemas/UserView'
```

### 8. Vendor extensions (`x-*` keys)

Use `#[Extension]` (repeatable) on a request class (form type, DTO) or response class
(view, DTO) to add OpenAPI specification extensions to its generated schema:

```php
use ChamberOrchestra\OpenApiDocBundle\Attribute\Extension;

#[Extension('x-entity', User::class)]
#[Extension('x-doc-group', 'users')]
class UserView implements ViewInterface
{
    public string $name;
}
```

Generates:

```yaml
UserView:
    properties:
        name: { type: string }
    required: [name]
    x-entity: App\Entity\User
    x-doc-group: users
```

The extension name must start with `x-`; values may be any scalar, array, or null.

Notes:

- For **property-level** extensions, use the existing `#[Property(attr: [...])]`:
  `#[Property(attr: ['x-faker' => 'email'])]`.
- GET/DELETE/HEAD request forms are expanded into query parameters and their schema is
  excluded from the output — extensions declared on such forms are not emitted.
- Extensions declared in `proto.yaml` remain untouched and merge as usual.

## Generating documentation

```bash
php bin/console openapi-doc:generate
```

Options:

```
--src         Source directory to scan (default: <project_dir>/src)
--output      Output file path      (default: <project_dir>/doc.yaml)
--proto       Proto YAML file path  (default: <project_dir>/proto.yaml)
--title       API title             (default: "API Documentation")
--doc-version API version string    (default: "1.0.0")
```

Example:

```bash
php bin/console openapi-doc:generate \
  --src src/Api \
  --output public/openapi.yaml \
  --proto proto.yaml \
  --title "My API" \
  --doc-version "2.1.0"
```

## Type mapping reference

### PHP types → OpenAPI

| PHP type | OpenAPI |
|---|---|
| `string` | `type: string` |
| `int` | `type: integer` |
| `float` | `type: number` |
| `bool` | `type: boolean` |
| `array` / `iterable` | `type: array` |
| `BackedEnum` | `type: string\|integer` + `enum: [...]` |
| `Uuid` / `Ulid` | `type: string, format: uuid` |
| `DateTime` / `DateTimeImmutable` | `type: string, format: date-time` |
| Custom class | `$ref: '#/components/schemas/ClassName'` |

### Form field types → OpenAPI

| Symfony type | OpenAPI |
|---|---|
| `TextType` | `type: string` |
| `IntegerType` | `type: integer` |
| `NumberType` | `type: number` |
| `CheckboxType` | `type: boolean` |
| `EmailType` | `type: string, format: email` |
| `UrlType` | `type: string, format: uri` |
| `DateType` | `type: string, format: date` |
| `DateTimeType` | `type: string, format: date-time` |
| `ChoiceType` | `type: string` + `enum: [...]` |
| `ChoiceType(multiple: true)` | `type: array, items: { enum: [...] }` |
| `CollectionType` | `type: array, items: { ... }` |
| `RepeatedType` | `type: object` with sub-properties |
| Custom `FormTypeInterface` | `$ref: '#/components/schemas/FormName'` |

## Architecture

```
Action class
  └─ Locator           scans src/ for #[Operation] + #[Route]
  └─ OperationDescriber
       └─ SecurityParser    #[IsGranted] → security placeholder
       └─ RouteParser       #[Route]     → path / method / operationId
       └─ OperationParser   #[Operation] → description / request / responses
       └─ ResponseParser    __invoke return type → ComponentDescriber
  └─ ComponentDescriber (lazy, per class)
       └─ FormParser    FormTypeInterface → schema from form fields + constraints
       └─ ViewParser    ViewInterface     → schema from public properties
       └─ ObjectParser  plain DTO         → schema from public properties
  └─ DocumentBuilder
       └─ merge proto.yaml
       └─ resolve 'default' security → first securityScheme
       └─ emit OpenAPI 3.0.1 YAML
```

## Large OpenAPI documents

When several operations describe the same public shape, reuse the same DTO
and serializer groups. The generator shares compatible response and media
schemas within one document. Keep input and output groups distinct whenever
the exposed fields differ. The generator also stops scanning references once
it has found all candidate components that must be retained.

The first unkeyed query DTO can share its parameter list across operations.
If a route also has path parameters, the serializer appends the query fields
in one step. When several DTOs supply the same field, the first mapping wins.
Explicit query parameters keep precedence.

For 100 operations sharing one 20-field DTO, path serialization used 68% less
CPU time and 40% less additional peak PHP memory in a local PHP 8.6 CLI run
with OPcache. Two overlapping DTOs reduced CPU time by 24%. Each comparison
used the median of nine paired runs against `6108eae` with byte-identical JSON.
Explicit query overrides showed no consistent speedup.

Local PHP 8.6.0 measurements on macOS ARM64 compared the serializer before
and after commit `ea685f8`. Each group contained 48 cases with identical
JSON output across the two implementations.

| Generation step | Median change |
| --- | ---: |
| Build response media entries | −10.1% extra PHP peak memory |
| Find references to components marked for exclusion in paths | −20.2% CPU time |
| Skip absent component candidates and stop completed schema scans | −85.2% extra PHP peak memory |

The path scan used less CPU in 42 of 48 cases. The gain depends on where
references occur. Measure a complete generation run against your own
`proto.yaml` before estimating build-time savings.

## Running tests

```bash
composer test           # all tests
composer test:unit      # unit tests only
composer test:integration  # integration tests only
```

## License

MIT
