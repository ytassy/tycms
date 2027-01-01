<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use RuntimeException;

/** Référence des signatures publiques/protégées de l’API d’extension V1. */
final class ExtensionApiSignatures
{
    /** Types du noyau déclarés dans les signatures V1. */
    public const KERNEL_TYPES = [
        'YTassy\\Tycms\\BaseApplicationItem',
        'YTassy\\Tycms\\DB\\ORM\\Annotation\\Hidden',
        'YTassy\\Tycms\\DB\\ORM\\BaseOrmObject',
        'YTassy\\Tycms\\DB\\ORM\\FieldDef',
        'YTassy\\Tycms\\Exceptions\\TechException',
        'YTassy\\Tycms\\Extensions\\BaseTemplate',
        'YTassy\\Tycms\\Lib\\Forms\\Form',
        'YTassy\\Tycms\\Lib\\Forms\\FormJson',
        'YTassy\\Tycms\\Response\\ExceptionResponse',
        'YTassy\\Tycms\\Response\\HtmlResponse',
        'YTassy\\Tycms\\Response\\RedirectResponse',
        'YTassy\\Tycms\\Routing\\Controller\\BaseController',
        'YTassy\\Tycms\\Tools\\HtmlTools',
        'YTassy\\Tycms\\Tools\\StringTools',
        'YTassy\\Tycms\\TraitFrameworkSharedExtensions',
        'YTassy\\Tycms\\WF\\BaseHelper',
        'YTassy\\Tycms\\WF\\BaseWF',
    ];

    /**
     * Services d’infrastructure exposés par BaseApplicationItem et le trait framework.
     * Ils ne sont pas des contrats V1, mais leur surface publique/protégée est
     * consommée par les extensions et doit rester stable pour la génération.
     */
    public const INFRASTRUCTURE_TYPES = [
        'YTassy\\Tycms\\Application',
        'YTassy\\Tycms\\DB\\Database',
        'YTassy\\Tycms\\Lib\\Forms\\FormFactory',
        'YTassy\\Tycms\\Lib\\ObjectValidator\\ObjectValidator',
        'YTassy\\Tycms\\Logging\\Logger',
        'YTassy\\Tycms\\Request\\Request',
        'YTassy\\Tycms\\Routing\\Router',
        'YTassy\\Tycms\\Session\\Session',
        'YTassy\\Tycms\\Session\\SessionManager',
        'YTassy\\Tycms\\User\\PendingMessageQueue',
    ];

    /** Classes de base et contexte du cycle de vie des extensions installées. */
    public const EXTENSION_LIFECYCLE_TYPES = [
        'YTassy\\Tycms\\Extensions\\BaseExtension',
        'YTassy\\Tycms\\Extensions\\BaseModule',
        'YTassy\\Tycms\\Extensions\\BasePlugin',
        'YTassy\\Tycms\\Extensions\\ExtensionRuntimeContext',
    ];

    public static function referencePath(): string
    {
        return dirname(__DIR__) . '/Fixtures/ExtensionApi/signatures-v1.json';
    }

    /** @return array<string, array<string, mixed>> */
    public static function collect(): array
    {
        $signatures = [];
        foreach (self::allTypes() as $type) {
            $signatures[$type] = self::typeSignature($type);
        }
        ksort($signatures);

        return $signatures;
    }

    /** @return list<string> */
    public static function allTypes(): array
    {
        $types = array_values(array_unique([
            ...self::v1Types(),
            ...self::KERNEL_TYPES,
            ...self::INFRASTRUCTURE_TYPES,
            ...self::EXTENSION_LIFECYCLE_TYPES,
        ]));
        sort($types);

        return $types;
    }

    /** @return list<string> */
    public static function v1Types(): array
    {
        $types = [];
        $base = APP_ROOT . '/releases/vdev/core_extensions';
        $directories = glob($base . '/*/ExtensionApi/V1', GLOB_ONLYDIR) ?: [];

        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            );
            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($base) + 1, -4);
                $fqcn = 'YTassy\\Tycms\\CoreExts\\' . str_replace('/', '\\', $relative);
                if (!self::typeExists($fqcn)) {
                    throw new RuntimeException('Type V1 introuvable pour ' . $file->getPathname());
                }
                $types[] = $fqcn;
            }
        }

        sort($types);
        return array_values(array_unique($types));
    }

    /** @return array<string, mixed> */
    public static function readReference(?string $path = null): array
    {
        $path ??= self::referencePath();
        if (!is_file($path)) {
            throw new RuntimeException(
                'Référence de signatures absente : ' . $path
                . '. Lancer php src/tools/extension_api_signatures.php.',
            );
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Référence de signatures invalide : ' . $path);
        }

        return $decoded;
    }

    public static function writeReference(?string $path = null): string
    {
        $path ??= self::referencePath();
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier de référence : ' . $directory);
        }

        file_put_contents(
            $path,
            json_encode(
                self::collect(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ) . "\n",
        );

        return $path;
    }

    /**
     * Compare deux références et renvoie les écarts lisibles.
     *
     * @param array<string, array<string, mixed>> $reference
     * @param array<string, array<string, mixed>> $actual
     * @return list<string>
     */
    public static function differences(array $reference, array $actual): array
    {
        $differences = [];

        foreach (array_diff_key($reference, $actual) as $type => $_) {
            $differences[] = 'Type supprimé : ' . $type;
        }
        foreach (array_diff_key($actual, $reference) as $type => $_) {
            $differences[] = 'Type ajouté : ' . $type;
        }

        foreach (array_intersect_key($reference, $actual) as $type => $expected) {
            $current = $actual[$type];

            foreach (['kind', 'abstract', 'final', 'readonly', 'parent', 'interfaces', 'traits', 'enumBackingType'] as $field) {
                if (($expected[$field] ?? null) !== ($current[$field] ?? null)) {
                    $differences[] = $type . ' : métadonnée modifiée (' . $field . ')';
                }
            }

            foreach (['methods', 'properties', 'constants', 'cases'] as $category) {
                $expectedMembers = $expected[$category] ?? [];
                $currentMembers = $current[$category] ?? [];

                foreach (array_diff_key($expectedMembers, $currentMembers) as $member => $_) {
                    $differences[] = $type . ' : ' . $category . ' ' . $member . ' supprimé';
                }
                foreach (array_diff_key($currentMembers, $expectedMembers) as $member => $_) {
                    $differences[] = $type . ' : ' . $category . ' ' . $member . ' ajouté';
                }
                foreach (array_intersect_key($expectedMembers, $currentMembers) as $member => $expectedMember) {
                    if ($expectedMember !== $currentMembers[$member]) {
                        $differences[] = $type . ' : ' . $category . ' ' . $member . ' modifié';
                    }
                }
            }
        }

        sort($differences);
        return $differences;
    }

    private static function typeExists(string $type): bool
    {
        return class_exists($type, true)
            || interface_exists($type, true)
            || trait_exists($type, true)
            || enum_exists($type, true);
    }

    /** @return array<string, mixed> */
    private static function typeSignature(string $type): array
    {
        $reflection = enum_exists($type, false) ? new ReflectionEnum($type) : new ReflectionClass($type);
        $kind = $reflection->isInterface()
            ? 'interface'
            : ($reflection->isTrait() ? 'trait' : ($reflection instanceof ReflectionEnum ? 'enum' : 'class'));
        $parent = $reflection->getParentClass();
        $signature = [
            'kind' => $kind,
            'abstract' => $reflection->isAbstract(),
            'final' => $reflection->isFinal(),
            'readonly' => $reflection->isReadOnly(),
            'parent' => $parent === false ? null : $parent->getName(),
            'interfaces' => $reflection->getInterfaceNames(),
            'traits' => $reflection->getTraitNames(),
        ];
        sort($signature['interfaces']);
        sort($signature['traits']);

        if ($reflection instanceof ReflectionEnum) {
            $signature['enumBackingType'] = self::formatType($reflection->getBackingType());
        } else {
            $signature['enumBackingType'] = null;
        }

        $methods = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_PROTECTED) as $method) {
            if ($method->getDeclaringClass()->getName() !== $type) {
                continue;
            }
            $parameters = [];
            foreach ($method->getParameters() as $parameter) {
                $parameterSignature = [
                    'name' => $parameter->getName(),
                    'type' => self::formatType($parameter->getType()),
                    'byReference' => $parameter->isPassedByReference(),
                    'variadic' => $parameter->isVariadic(),
                ];
                if ($parameter->isDefaultValueAvailable()) {
                    $parameterSignature['default'] = self::serializedValue($parameter->getDefaultValue());
                }
                $parameters[] = $parameterSignature;
            }
            $methods[$method->getName()] = [
                'visibility' => $method->isPublic() ? 'public' : 'protected',
                'static' => $method->isStatic(),
                'abstract' => $method->isAbstract(),
                'final' => $method->isFinal(),
                'returnsReference' => $method->returnsReference(),
                'returnType' => self::formatType($method->getReturnType()),
                'parameters' => $parameters,
            ];
        }
        ksort($methods);
        $signature['methods'] = $methods;

        $properties = [];
        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC | ReflectionProperty::IS_PROTECTED) as $property) {
            if ($property->getDeclaringClass()->getName() !== $type) {
                continue;
            }
            $propertySignature = [
                'visibility' => $property->isPublic() ? 'public' : 'protected',
                'static' => $property->isStatic(),
                'readonly' => $property->isReadOnly(),
                'type' => self::formatType($property->getType()),
            ];
            if ($property->hasDefaultValue()) {
                $propertySignature['default'] = self::serializedValue($property->getDefaultValue());
            }
            $properties[$property->getName()] = $propertySignature;
        }
        ksort($properties);
        $signature['properties'] = $properties;

        $constants = [];
        foreach ($reflection->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC | ReflectionClassConstant::IS_PROTECTED) as $constant) {
            if ($constant->getDeclaringClass()->getName() !== $type) {
                continue;
            }
            if ($reflection instanceof ReflectionEnum && $reflection->hasCase($constant->getName())) {
                continue;
            }
            $constants[$constant->getName()] = [
                'visibility' => $constant->isPublic() ? 'public' : 'protected',
                'final' => $constant->isFinal(),
                'value' => self::serializedValue($constant->getValue()),
            ];
        }
        ksort($constants);
        $signature['constants'] = $constants;

        $cases = [];
        if ($reflection instanceof ReflectionEnum) {
            foreach ($reflection->getCases() as $case) {
                $cases[$case->getName()] = $case instanceof ReflectionEnumBackedCase
                    ? $case->getBackingValue()
                    : null;
            }
            ksort($cases);
        }
        $signature['cases'] = $cases;

        return $signature;
    }

    private static function formatType(?ReflectionType $type): ?string
    {
        if ($type === null) {
            return null;
        }
        if ($type instanceof ReflectionNamedType) {
            $name = $type->getName();
            $special = in_array($name, ['self', 'parent', 'static'], true);
            $display = $type->isBuiltin() || $special ? $name : '\\' . ltrim($name, '\\');
            if ($type->allowsNull() && !in_array($name, ['mixed', 'null'], true)) {
                $display = '?' . $display;
            }

            return $display;
        }
        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $parts = array_map(
                static fn (ReflectionType $part): string => (string) self::formatType($part),
                $type->getTypes(),
            );
            sort($parts);
            return implode(
                $type instanceof ReflectionUnionType ? '|' : '&',
                $parts,
            );
        }

        return (string) $type;
    }

    private static function serializedValue(mixed $value): string
    {
        try {
            return serialize($value);
        } catch (\Throwable) {
            return 'unserializable:' . get_debug_type($value);
        }
    }
}
