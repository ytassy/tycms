<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Query;

use InvalidArgumentException;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;

/**
 * Template SQL d’un dataset.
 *
 * Syntaxe :
 * - `{{nom}}` insère la valeur typée d’un paramètre déclaré ;
 * - `[[ ... ]]` retire tout le bloc lorsque l’un des paramètres qu’il contient
 *   n’a pas de valeur ;
 * - `{{space_id}}` est toujours résolu avec le Space de la requête.
 *
 * Les valeurs ne sont jamais concaténées telles quelles : elles passent par le
 * quote SQL fourni par l’appelant. Le nom d’un paramètre ne peut pas désigner
 * une colonne ou une table.
 */
final class DatasetSqlTemplate
{
    private const MAX_LENGTH = 20000;
    private const VARIABLE_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/';

    private readonly string $template;

    /** @var array<string, DatasetParameter> */
    private array $parameters = [];

    /** @var list<array<string, mixed>> */
    private array $nodes = [];

    /**
     * @param list<DatasetParameter> $parameters
     */
    public function __construct(string $template, array $parameters)
    {
        $template = trim($template);

        if ($template === '') {
            throw new InvalidArgumentException('Le modèle SQL est vide.');
        }

        if (strlen($template) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Le modèle SQL est trop long.');
        }

        $this->template = $template;

        foreach ($parameters as $parameter) {
            if (!$parameter instanceof DatasetParameter) {
                throw new InvalidArgumentException('Paramètre de dataset invalide.');
            }

            if (isset($this->parameters[$parameter->name])) {
                throw new InvalidArgumentException('Paramètre en double : ' . $parameter->name);
            }

            $this->parameters[$parameter->name] = $parameter;
        }

        $index = 0;
        $this->nodes = $this->parseNodes($this->template, $index, false);

        if ($index < strlen($this->template)) {
            throw new InvalidArgumentException('Fin de modèle SQL inattendue.');
        }

        // Tout placeholder doit être déclaré, sauf space_id qui est réservé.
        foreach (array_keys($this->collectVariables($this->nodes)) as $name) {
            if ($name === DatasetParameter::SPACE_PARAMETER) {
                continue;
            }

            if (!isset($this->parameters[$name])) {
                throw new InvalidArgumentException('Paramètre SQL non déclaré : ' . $name);
            }
        }
    }

    /** Valide le modèle sans construire d’instance conservée. */
    public static function validate(string $template, array $parameters): void
    {
        new self($template, $parameters);
    }

    /**
     * Paramètres que l’utilisateur doit fournir.
     *
     * Un paramètre n’est requis que s’il apparaît hors d’un bloc optionnel et
     * n’a pas de valeur par défaut. Cette règle découle du SQL et ne peut pas
     * contredire la présence des blocs.
     *
     * @return list<string>
     */
    public function requiredParameterNames(): array
    {
        $required = [];

        foreach ($this->nodes as $node) {
            if ($node['type'] !== 'var') {
                continue;
            }

            $name = $node['name'];

            if ($name === DatasetParameter::SPACE_PARAMETER) {
                continue;
            }

            if (($this->parameters[$name]->default ?? null) !== null) {
                continue;
            }

            $required[$name] = true;
        }

        return array_keys($required);
    }

    /**
     * @param array<string, mixed> $values
     * @param callable(string|int|float|bool): string $quote
     */
    public function render(array $values, int $spaceId, callable $quote): string
    {
        $resolved = $this->resolve($values, $spaceId);
        $sql = $this->renderNodes($this->nodes, $resolved, $quote);

        if (trim($sql) === '') {
            throw new InvalidArgumentException('La requête SQL est vide après résolution des paramètres.');
        }

        return $sql;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, array{present: bool, value: mixed}>
     */
    private function resolve(array $values, int $spaceId): array
    {
        $resolved = [
            DatasetParameter::SPACE_PARAMETER => ['present' => true, 'value' => $spaceId],
        ];

        foreach ($this->parameters as $name => $parameter) {
            if (array_key_exists($name, $values)) {
                $normalized = $parameter->normalize($values[$name]);
                $resolved[$name] = ['present' => $normalized !== null, 'value' => $normalized];
                continue;
            }

            if ($parameter->default !== null) {
                $normalized = $parameter->normalize($parameter->default);
                $resolved[$name] = ['present' => $normalized !== null, 'value' => $normalized];
                continue;
            }

            $resolved[$name] = ['present' => false, 'value' => null];
        }

        return $resolved;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param array<string, array{present: bool, value: mixed}> $resolved
     * @param callable(string|int|float|bool): string $quote
     */
    private function renderNodes(array $nodes, array $resolved, callable $quote): string
    {
        $sql = '';

        foreach ($nodes as $node) {
            if ($node['type'] === 'text') {
                $sql .= $node['value'];
                continue;
            }

            if ($node['type'] === 'var') {
                $name = $node['name'];

                if (!$resolved[$name]['present']) {
                    throw new InvalidArgumentException('Paramètre requis manquant : ' . $name);
                }

                $sql .= $name === DatasetParameter::SPACE_PARAMETER
                    ? (string) (int) $resolved[$name]['value']
                    : $this->parameters[$name]->sqlLiteral($resolved[$name]['value'], $quote);
                continue;
            }

            if ($node['type'] === 'block' && $this->blockIsResolved($node, $resolved)) {
                $sql .= $this->renderNodes($node['children'], $resolved, $quote);
            }
        }

        return $sql;
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, array{present: bool, value: mixed}> $resolved
     */
    private function blockIsResolved(array $node, array $resolved): bool
    {
        foreach (array_keys($node['variables']) as $name) {
            if (!$resolved[$name]['present']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Découpe le modèle en texte, variables et blocs optionnels.
     *
     * @return list<array<string, mixed>>
     */
    private function parseNodes(string $template, int &$index, bool $insideBlock): array
    {
        $nodes = [];
        $length = strlen($template);

        while ($index < $length) {
            $found = preg_match('/\{\{|\[\[|\]\]/', $template, $match, PREG_OFFSET_CAPTURE, $index);

            if ($found !== 1) {
                $nodes[] = ['type' => 'text', 'value' => substr($template, $index)];
                $index = $length;
                break;
            }

            $token = $match[0][0];
            $position = $match[0][1];

            if ($position > $index) {
                $nodes[] = [
                    'type' => 'text',
                    'value' => substr($template, $index, $position - $index),
                ];
            }

            if ($token === ']]') {
                if (!$insideBlock) {
                    throw new InvalidArgumentException('Bloc optionnel fermé sans ouverture.');
                }

                $index = $position + 2;
                return $nodes;
            }

            if ($token === '[[') {
                $index = $position + 2;
                $children = $this->parseNodes($template, $index, true);
                $nodes[] = [
                    'type' => 'block',
                    'children' => $children,
                    'variables' => $this->collectVariables($children),
                ];
                continue;
            }

            // Variable {{ nom }}.
            $end = strpos($template, '}}', $position + 2);

            if ($end === false) {
                throw new InvalidArgumentException('Variable SQL non fermée.');
            }

            $name = trim(substr($template, $position + 2, $end - $position - 2));

            if (preg_match(self::VARIABLE_PATTERN, $name) !== 1) {
                throw new InvalidArgumentException('Nom de variable SQL invalide : ' . $name);
            }

            $nodes[] = ['type' => 'var', 'name' => $name];
            $index = $end + 2;
        }

        if ($insideBlock) {
            throw new InvalidArgumentException('Bloc optionnel non fermé.');
        }

        return $nodes;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return array<string, true>
     */
    private function collectVariables(array $nodes): array
    {
        $names = [];

        foreach ($nodes as $node) {
            if ($node['type'] === 'var') {
                $names[$node['name']] = true;
                continue;
            }

            if ($node['type'] === 'block') {
                foreach (array_keys($node['variables']) as $name) {
                    $names[$name] = true;
                }
            }
        }

        return $names;
    }
}
