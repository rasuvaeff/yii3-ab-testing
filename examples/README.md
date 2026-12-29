# Examples

Every script runs on its own: no server, no database, no configuration.

| Script | Shows | Needs a server? |
|---|---|---|
| `basic-usage.php` | The params and the container of an application: targeting by device, a page through the middleware, an order that comes back by its receipt | No |

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/basic-usage.php
```
