<?php

declare(strict_types=1);

function preparePerconaProcessEnvironment(array $environment, array $overrides): array
{
    $loadedVariables = explode(',', $environment['SYMFONY_DOTENV_VARS'] ?? '');
    $environment['SYMFONY_DOTENV_VARS'] = implode(',', array_filter(
        $loadedVariables,
        static fn (string $name): bool => $name !== '' && !array_key_exists($name, $overrides),
    ));

    return array_replace($environment, $overrides);
}
