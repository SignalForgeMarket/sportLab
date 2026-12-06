<?php

namespace App\Analysis\Stakes;

use App\Analysis\Support\Json;

/**
 * Reads the ESPN standings ("apis/v2/sports/{sport}/standings").
 */
final class Standings
{
    /**
     * "10-2" -> [10, 2]; "7-3-1" -> [7, 3, 1]; the NHL "17-8-3, 37 PTS" -> [17, 8, 3].
     *
     * @return list<int>|null
     */
    public static function record(mixed $value): ?array
    {
        $parts = explode('-', explode(',', (string) (is_scalar($value) ? $value : ''))[0]);
        if (! in_array(count($parts), [2, 3], true)) {
            return null;
        }
        foreach ($parts as $part) {
            if (! ctype_digit(trim($part))) {
                return null;
            }
        }

        return array_map(fn (string $p) => (int) trim($p), $parts);
    }

    /**
     * Each team's standing, keyed by ESPN team id. The group is the
     * conference: the first level under the league. When the entries sit one
     * level deeper (the NFL and NHL at level=3), that node is the division.
     *
     * @return array<string, Standing>
     */
    public static function parse(mixed $payload, bool $soccer = false): array
    {
        $out = [];
        $walk = function (mixed $node, array $path) use (&$walk, &$out, $soccer): void {
            if (! is_array($node)) {
                return;
            }
            $name = (string) (Json::text($node['name'] ?? null) ?? Json::text($node['abbreviation'] ?? null) ?? '');
            $here = [...$path, $name];
            $entries = Json::obj($node['standings'] ?? null)['entries'] ?? null;
            if (is_array($entries)) {
                $group = $here[1] ?? $name;
                $division = count($here) > 2 ? $name : null;
                foreach ($entries as $entry) {
                    $row = self::entry($entry, $group, $division, $soccer);
                    if ($row !== null) {
                        $out[$row->teamId] = $row;
                    }
                }
            }
            foreach (Json::list($node['children'] ?? null) as $child) {
                $walk($child, $here);
            }
        };
        $walk($payload, []);

        return $out;
    }

    private static function entry(mixed $entry, string $group, ?string $division, bool $soccer): ?Standing
    {
        $entry = Json::obj($entry);
        $team = Json::obj($entry['team'] ?? null);
        $teamId = Json::text($team['id'] ?? null);
        if ($teamId === null) {
            return null;
        }
        $stats = [];
        $overall = null;
        $conference = null;
        foreach (Json::list($entry['stats'] ?? null) as $stat) {
            $stat = Json::obj($stat);
            $name = Json::text($stat['name'] ?? null);
            $summary = $stat['summary'] ?? $stat['displayValue'] ?? null;
            if (($stat['type'] ?? null) === 'vsconf' && $conference === null) {
                $conference = self::record($summary);

                continue;
            }
            if ($name === 'overall' && $overall === null) {
                // "10-2" or "7-3-1". College standings send no losses stat,
                // so the overall record is the first source.
                $overall = self::record($summary);

                continue;
            }
            $value = Json::float($stat['value'] ?? null) ?? Json::float($stat['displayValue'] ?? null);
            // College standings repeat every stat for the home/road/conference
            // splits; the first one is the overall value.
            if ($name !== null && $value !== null && ! array_key_exists($name, $stats)) {
                $stats[$name] = $value;
            }
        }
        if ($soccer || $overall === null) {
            // A soccer "overall" record reads wins-draws-losses, so the
            // separate stats are used instead.
            if (! isset($stats['wins'], $stats['losses'])) {
                return null;
            }
            $overall = [(int) $stats['wins'], (int) $stats['losses'], (int) ($stats['ties'] ?? 0)];
        }
        $seed = $stats['playoffSeed'] ?? null;
        $note = Json::obj($entry['note'] ?? null);

        return new Standing(
            teamId: $teamId,
            group: $group,
            wins: $overall[0],
            losses: $overall[1],
            ties: $overall[2] ?? 0,
            seed: $seed ? (int) $seed : null,
            division: $division,
            conference: $conference,
            points: isset($stats['points']) ? (int) $stats['points'] : null,
            rank: isset($stats['rank']) ? (int) $stats['rank'] : null,
            note: Json::text($note['description'] ?? null),
        );
    }
}
