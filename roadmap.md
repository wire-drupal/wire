- [ ] Implement File Download.
- [ ] Provide Sorting Trait
- [ ] Provide Test Base Class and tests.
- [ ] Provide a way to add custom middlewares.
- [ ] Defer model by default.
- [ ] Explore Validation and ErrorBag improvements.
- [ ] Bind temporary upload names to the user: `finishUpload` accepts any file name in the `wire-file` directory.
- [ ] Limit upload disk use: a byte quota per IP, or a size cap on the `wire-file` directory.


## Allowed Twig methods in classes to be added to settings.php

```php
$settings['twig_sandbox_allowed_classes'] = [
  '\Drupal\wire\TemporaryUploadedFile',
  '\Illuminate\Support\MessageBag'
];
```
