<?php

declare(strict_types = 1);

namespace App\Infrastructure\DependencyInjection;

use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;
use App\Infrastructure\ApiPlatform\Shared\Attribute\OutputMapper;
use App\Infrastructure\ApiPlatform\Shared\Mapper\GenericOutputMapper;
use App\Infrastructure\ApiPlatform\Shared\Mapper\OutputMapperInterface;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Finder\Finder;

/**
 * Compiler pass for automatic discovery of output mappers using attributes
 *
 * This pass scans the codebase for classes marked with the #[OutputMapper] attribute
 * and automatically registers them as services with the app.output_mapper tag.
 * This eliminates the need to manually register mappers in services.yaml.
 *
 * NOTA (out/2026): saiu o import de Reference, que não era usado.
 *
 * @phpstan-type ManualMapper array{class: class-string, priority: int, type: 'manual'}
 * @phpstan-type AutoMapper array{class: class-string, priority: int, type: 'auto', dto_class: class-string, field_map: array<string, string>, exclude_fields: array<string>, strategy: string}
 */
final class OutputMapperDiscoveryPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $mappers = $this->discover($container->getParameter('kernel.project_dir').'/src/Infrastructure/ApiPlatform');

        // Sort by priority (higher priority first)
        usort($mappers, static fn(array $a, array $b): int => $b['priority'] <=> $a['priority']);

        foreach ($mappers as $mapper) {
            if ($mapper['type'] === 'manual') {
                $this->registerManualMapper(
                    $container,
                    $mapper['class'],
                    $mapper['priority'],
                );
            } else {
                $this->registerAutoMapper($container, $mapper);
            }
        }
    }

    /**
     * Finds the mappers in the mapper and model directories
     *
     * @param string $directory
     *
     * @return list<ManualMapper|AutoMapper>
     */
    private function discover(string $directory): array
    {
        $finder = new Finder();
        $finder
            ->files()
            ->name('*.php')
            ->in($directory)
            ->path('#/(Model|Mapper)/#')
            ->ignoreUnreadableDirs()
            ->exclude(['Trait', 'Interface', 'Abstract']);

        $mappers = [];

        foreach ($finder as $file) {
            $className = $this->getClassNameFromFile($file->getPathname());

            if ($className !== null && class_exists($className)) {
                $mappers[] = $this->mapperOf(new ReflectionClass($className));
            }
        }

        return array_values(array_filter($mappers));
    }

    /**
     * The mapper that a class declares with its attribute; null = none, or disabled
     *
     * @param ReflectionClass<object> $class
     *
     * @return ManualMapper|AutoMapper|null
     */
    private function mapperOf(ReflectionClass $class): ?array
    {
        if ($class->isAbstract()) {
            return null;
        }

        // Manual OutputMapper classes
        if ($class->implementsInterface(OutputMapperInterface::class)) {
            $attribute = ($class->getAttributes(OutputMapper::class)[0] ?? null)?->newInstance();

            return $attribute?->enabled === true ? [
                'class' => $class->getName(),
                'priority' => $attribute->priority,
                'type' => 'manual',
            ] : null;
        }

        // Output Models with AutoMapFromDto attribute
        $attribute = ($class->getAttributes(AutoMapFromDto::class)[0] ?? null)?->newInstance();

        return $attribute?->enabled === true ? [
            'class' => $class->getName(),
            'priority' => $attribute->priority,
            'type' => 'auto',
            'dto_class' => $attribute->dtoClass,
            'field_map' => $attribute->fieldMap,
            'exclude_fields' => $attribute->excludeFields,
            'strategy' => $attribute->strategy,
        ] : null;
    }

    /**
     * Registers a manual mapper as a service with the output_mapper tag
     */
    private function registerManualMapper(
        ContainerBuilder $container,
        string $className,
        int $priority,
    ): void {
        if ($container->hasDefinition($className)) {
            $definition = $container->getDefinition($className);
        } else {
            $definition = new Definition($className);
            $definition->setAutowired(true);
            $definition->setAutoconfigured(true);
            $container->setDefinition($className, $definition);
        }

        // Add the tag for automatic registration in OutputMapperRegistry
        $definition->addTag('app.output_mapper', ['priority' => $priority]);
    }

    /**
     * Registers an auto mapper (from Output Model with AutoMapFromDto attribute)
     *
     * @param AutoMapper $mapperConfig
     */
    private function registerAutoMapper(
        ContainerBuilder $container,
        array $mapperConfig,
    ): void {
        // Create a unique service ID for the auto mapper
        $serviceId =
            'app.auto_mapper.'.
            str_replace("\\", '_', strtolower($mapperConfig['class']));

        // Create the GenericOutputMapper definition
        $definition = new Definition(GenericOutputMapper::class);
        $definition->setArguments([
            $mapperConfig['class'], // outputClass
            $mapperConfig['dto_class'], // dtoClass
            $mapperConfig['field_map'], // fieldMap
            $mapperConfig['exclude_fields'], // excludeFields
            $mapperConfig['strategy'], // strategy
        ]);
        $definition->setAutowired(false); // Don't autowire, we're providing all args
        $definition->setPublic(false);

        $container->setDefinition($serviceId, $definition);

        // Add the tag for automatic registration in OutputMapperRegistry
        $definition->addTag('app.output_mapper', [
            'priority' => $mapperConfig['priority'],
        ]);
    }

    /**
     * Extracts the fully qualified class name from a PHP file
     */
    private function getClassNameFromFile(string $filePath): ?string
    {
        $content = file_get_contents($filePath);

        if ($content === false) {
            return null;
        }

        // Extract namespace
        $namespace = null;
        if (preg_match('/^namespace\s+([^;]+);/m', $content, $matches) === 1) {
            $namespace = trim($matches[1]);
        }

        // Extract class name
        if (preg_match('/^(?:(?:abstract|final|readonly)\s+)*class\s+(\w+)/m', $content, $matches) !== 1) {
            return null;
        }

        return $namespace === null ? $matches[1] : $namespace."\\".$matches[1];
    }
}
