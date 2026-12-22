<?php
declare(strict_types=1);

namespace Wf\View;

use Closure;
use Wf\Domain\Money;
use Wf\Security\Validator;

/**
 * Il conflitto di scrittura che si legge e si risolve.
 *
 * Il modulo rifiutato torna intatto con il confronto campo per campo e la scelta fra il proprio valore e
 * quello di adesso; chi non sceglie tiene il proprio.
 */
final class Conflict
{
    /** Il prefisso del campo di scelta, seguito dal nome del campo. */
    public const CHOICE_PREFIX = 'resolve_';

    /** Tiene il valore scritto: è la scelta di partenza. */
    public const MINE = ConflictChoice::Mine->value;

    /** Prende il valore di adesso. */
    public const THEIRS = ConflictChoice::Theirs->value;

    /** @var list<string> */
    public const CHOICES = [self::MINE, self::THEIRS];

    /**
     * Le voci di schema dei campi di scelta, una per campo.
     *
     * @param array<string, array<string, mixed>> $plan
     * @return array<string, array<string, mixed>>
     */
    public static function schema(array $plan): array
    {
        $choices = [];

        foreach (array_keys($plan) as $name) {
            $choices[self::CHOICE_PREFIX . $name] = ['type' => Validator::CHOICE, 'values' => self::CHOICES];
        }

        return $choices;
    }

    /**
     * I campi per cui l'invio prende il valore di adesso.
     *
     * @param list<string> $names
     * @param Closure(string): ?string $form legge un campo dell'invio
     * @return list<string>
     */
    public static function taken(array $names, Closure $form): array
    {
        $taken = [];

        foreach ($names as $name) {
            if ($form(self::CHOICE_PREFIX . $name) === self::THEIRS) {
                $taken[] = $name;
            }
        }

        return $taken;
    }

    /**
     * I valori da scrivere con le scelte applicate.
     *
     * @param array<string, string> $submitted
     * @param array<string, string> $current
     * @param list<string> $taken
     * @return array<string, string>
     */
    public static function resolve(array $submitted, array $current, array $taken): array
    {
        foreach ($taken as $name) {
            if (array_key_exists($name, $current)) {
                $submitted[$name] = $current[$name];
            }
        }

        return $submitted;
    }

    /**
     * Le differenze campo per campo, confrontate per valore e non per grafia.
     *
     * @param list<array{0: string, 1: array<string, mixed>}> $fields
     * @param array<string, string> $submitted
     * @param array<string, string> $current
     * @param string $empty la parola per un valore vuoto
     * @param bool $veiled se gli importi sono nascosti
     * @return list<array{name: string, label: string, mine: string, theirs: string, written: string, current: string}>
     */
    public static function differences(array $fields, array $submitted, array $current, string $empty, bool $veiled = false): array
    {
        $differences = [];

        foreach ($fields as $entry) {
            if ($entry[0] !== Component::FIELD) {
                continue;
            }

            $field = $entry[1];
            $name = (string) $field['name'];

            if (!array_key_exists($name, $submitted) || !array_key_exists($name, $current)) {
                continue;
            }

            $mine = trim((string) $submitted[$name]);
            $theirs = trim((string) $current[$name]);

            if (self::same($field, $mine, $theirs)) {
                continue;
            }

            $differences[] = [
                'name' => $name,
                'label' => (string) $field['label'],
                'mine' => self::shown($field, $mine, $empty, $veiled),
                'theirs' => self::shown($field, $theirs, $empty, $veiled),
                'written' => $mine,
                'current' => $theirs,
            ];
        }

        return $differences;
    }

    /**
     * Il blocco in testa al modulo rifiutato, con una scelta per ogni campo diverso.
     *
     * @param list<array{name: string, label: string, mine: string, theirs: string, written: string, current: string}> $differences
     * @param array{title: string, lead: string, agreed: string, theirs: string, mine: string, note: string, reopen: string, path: string} $texts
     * @param bool $arrival se il blocco prende il fuoco all'arrivo
     */
    public static function block(string $id, array $differences, array $texts, bool $arrival = true): string
    {
        return Component::render(Component::CONFLICT, [
            'id' => $id,
            'arrival' => $arrival,
            'title' => $texts['title'],
            'lead' => $differences === [] ? $texts['agreed'] : $texts['lead'],
            'fields' => array_map(static fn (array $difference): array => [
                'name' => self::CHOICE_PREFIX . $difference['name'],
                'id' => $id . '-' . $difference['name'],
                'label' => $difference['label'],
                'field' => $difference['name'],
                'mine' => $difference['mine'],
                'theirs' => $difference['theirs'],
                'written' => $difference['written'],
                'current' => $difference['current'],
            ], $differences),
            'theirsValue' => self::THEIRS,
            'mineValue' => self::MINE,
            'theirsLabel' => $texts['theirs'],
            'mineLabel' => $texts['mine'],
            'note' => $texts['note'],
            'reopen' => ['label' => $texts['reopen'], 'path' => $texts['path']],
        ]);
    }

    /**
     * Il blocco composto con le parole del catalogo.
     *
     * @param list<array{0: string, 1: array<string, mixed>}> $fields
     * @param array{submitted: array<string, string>, current: array<string, string>, veiled?: bool} $comparison
     * @param Closure(string): string $text
     * @param string $path l'indirizzo della scheda
     */
    public static function composed(string $id, array $fields, array $comparison, Closure $text, string $path): string
    {
        $differences = self::differences(
            $fields,
            $comparison['submitted'],
            $comparison['current'],
            $text('conflict.blank'),
            $comparison['veiled'] ?? false,
        );

        return self::block($id, $differences, [
            'title' => $text('conflict.title'),
            'lead' => $text('conflict.lead'),
            'agreed' => $text('conflict.agreed'),
            'theirs' => $text('conflict.theirs'),
            'mine' => $text('conflict.mine'),
            'note' => $text('conflict.note'),
            'reopen' => $text('conflict.reopen'),
            'path' => $path,
        ]);
    }

    /**
     * Se due valori scritti valgono la stessa cosa.
     *
     * @param array<string, mixed> $field
     */
    private static function same(array $field, string $mine, string $theirs): bool
    {
        if ($mine === $theirs) {
            return true;
        }

        if (($field['inputmode'] ?? null) === 'decimal') {
            $left = $mine === '' ? 0 : Money::parse($mine);
            $right = $theirs === '' ? 0 : Money::parse($theirs);

            return $left !== null && $left === $right;
        }

        return false;
    }

    /**
     * Il valore come lo legge una persona.
     *
     * @param array<string, mixed> $field
     */
    private static function shown(array $field, string $value, string $empty, bool $veiled): string
    {
        if ($value === '') {
            return $empty;
        }

        if (($field['inputmode'] ?? null) === 'decimal') {
            $parsed = Money::parse($value);

            if ($parsed !== null) {
                return ($field['money'] ?? false) && $veiled ? Formatter::VEIL : Money::write($parsed);
            }
        }

        foreach ((array) ($field['options'] ?? []) as $option) {
            if (is_array($option) && (string) ($option['value'] ?? '') === $value) {
                return (string) ($option['label'] ?? $value);
            }
        }

        return $value;
    }
}
