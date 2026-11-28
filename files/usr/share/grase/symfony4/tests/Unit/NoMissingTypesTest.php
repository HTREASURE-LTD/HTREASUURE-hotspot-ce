<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Library upgrades rename classes (e.g. Doctrine\Common\Persistence\ObjectManager
 * became Doctrine\Persistence\ObjectManager). PHP only notices a dead type hint
 * when that code runs, so a renamed class can hide until a user clicks the one
 * form that uses it. Load every class in src/ and check that each parameter,
 * return and property type, `use` import and inline \FQCN still exists.
 */
class NoMissingTypesTest extends TestCase
{
    private const BUILTIN = ['self', 'static', 'parent', 'mixed', 'void', 'never', 'null', 'false', 'true',
        'int', 'float', 'string', 'bool', 'array', 'iterable', 'callable', 'object'];

    public function testAllReferencedTypesExist(): void
    {
        $src = \dirname(__DIR__, 2) . '/src';
        $problems = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Migrations/')) {
                continue;
            }
            $rel = substr($file->getPathname(), \strlen($src) + 1);
            $code = file_get_contents($file->getPathname());
            $problems = array_merge($problems, $this->checkImportsAndInlineNames($rel, $code));

            if (!preg_match('/^namespace\s+([^;]+);/m', $code, $ns)
                || !preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+(\w+)/m', $code, $cn)) {
                continue;
            }
            $problems = array_merge($problems, $this->checkSignatures($rel, $ns[1] . '\\' . $cn[1]));
        }

        self::assertSame([], array_values(array_unique($problems)), "Dead class references:\n" . implode("\n", $problems));
    }

    private static function exists(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name);
    }

    private function checkImportsAndInlineNames(string $rel, string $code): array
    {
        $problems = [];
        // `use Foo\Bar;` imports of classes (namespace aliases such as `use Doctrine\ORM\Mapping as ORM` are skipped)
        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+);/m', $code, $imports);
        foreach ($imports[1] as $name) {
            if (!self::exists($name) && !$this->isNamespace($name)) {
                $problems[] = "$rel: imports missing $name";
            }
        }
        // Inline \Fully\Qualified\Names outside strings and comments
        $stripped = preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#', "#'(?:[^'\\\\]|\\\\.)*'#", '#"(?:[^"\\\\]|\\\\.)*"#'], '', $code);
        preg_match_all('/(?<![\w\\\\])\\\\([A-Z][A-Za-z0-9_]*(?:\\\\[A-Za-z0-9_]+)+)/', $stripped, $inline);
        foreach (array_unique($inline[1]) as $name) {
            if (!self::exists($name) && !\function_exists($name) && !\defined($name)) {
                $problems[] = "$rel: references missing \\$name";
            }
        }

        return $problems;
    }

    private function isNamespace(string $name): bool
    {
        // A namespace import is valid if some loaded/autoloadable class lives under it
        foreach (array_keys(require \dirname(__DIR__, 2) . '/vendor/composer/autoload_psr4.php') as $prefix) {
            if (str_starts_with($name . '\\', $prefix) || str_starts_with($prefix, $name . '\\')) {
                return true;
            }
        }

        return false;
    }

    private function checkSignatures(string $rel, string $class): array
    {
        try {
            $reflection = new \ReflectionClass($class);
        } catch (\Throwable $e) {
            return ["$rel: cannot load $class: " . $e->getMessage()];
        }
        $problems = [];
        $check = function (?\ReflectionType $type, string $where) use (&$problems, $rel): void {
            if ($type === null) {
                return;
            }
            foreach ($type instanceof \ReflectionNamedType ? [$type] : $type->getTypes() as $named) {
                if ($named instanceof \ReflectionNamedType
                    && !\in_array(strtolower($named->getName()), self::BUILTIN, true)
                    && !self::exists($named->getName())) {
                    $problems[] = "$rel: $where uses missing type {$named->getName()}";
                }
            }
        };
        foreach ($reflection->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }
            foreach ($method->getParameters() as $parameter) {
                $check($parameter->getType(), "{$method->getName()}(\${$parameter->getName()})");
            }
            $check($method->getReturnType(), "{$method->getName()}() return");
        }
        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() === $class) {
                $check($property->getType(), "\${$property->getName()}");
            }
        }

        return $problems;
    }
}
