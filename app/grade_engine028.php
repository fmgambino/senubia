<?php
declare(strict_types=1);

/** Numeric input. Empty/zero means remove; negative, nonnumeric and outside 1..10 are invalid. */
function snb027_grade_value(mixed $value): ?float {
    if ($value === null || (is_string($value) && trim($value) === '')) return null;
    if (is_bool($value) || (!is_string($value) && !is_int($value) && !is_float($value))) {
        throw new InvalidArgumentException('Ingresá una nota numérica del 1 al 10, cero o vacía para eliminar.');
    }
    if (is_string($value)) {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D', $value)) {
            throw new InvalidArgumentException('Ingresá una nota numérica del 1 al 10.');
        }
    }
    $value = (float) $value;
    if (!is_finite($value) || $value < 0 || $value > 10 || ($value > 0 && $value < 1)) {
        throw new InvalidArgumentException('La calificación debe estar entre 1 y 10.');
    }
    return $value === 0.0 ? null : $value;
}

/** Historic zeros corrupt neither averages nor official results. */
function snb027_historical_value(mixed $value): ?float {
    try { return snb027_grade_value($value); }
    catch (InvalidArgumentException $e) { return null; }
}
function snb027_category(mixed $category): string {
    $category = trim((string) ($category ?? ''));
    return match($category) {
        '', 'Oficial' => 'Oficial',
        'Aptitudes', 'Actitudes' => 'Actitudes',
        'Trabajo práctico', 'Trabajos Prácticos' => 'Trabajos Prácticos',
        default => $category,
    };
}
function snb027_activity_name(string $concept, string $category): string {
    $prefixes = match(snb027_category($category)) {
        'Actitudes' => ['Actitudes', 'Aptitudes'],
        'Trabajos Prácticos' => ['Trabajo práctico', 'Trabajos Prácticos'],
        default => [$category],
    };
    foreach ($prefixes as $prefix) {
        if (str_starts_with($concept, $prefix.' · ')) return trim(substr($concept, strlen($prefix.' · ')));
    }
    return trim($concept);
}
function snb027_canonical_record(array $record): array {
    $record['category'] = snb027_category($record['category'] ?? null);
    if ($record['category'] === 'Oficial' && preg_match('/^[123]° Trimestre$/u',(string)($record['period']??''))) {
        $record['concept'] = 'Nota trimestral';
    } elseif ($record['category'] === 'Oficial' && preg_match('/^Recuperación [123]° Trimestre$/u',(string)($record['period']??''))) {
        $record['concept'] = 'Nota de recuperación';
    } elseif ($record['category'] !== 'Oficial') {
        $record['concept'] = $record['category'].' · '.snb027_activity_name((string) ($record['concept'] ?? ''), $record['category']);
    }
    return $record;
}
function snb027_display_record(array $record): array {
    $record = snb027_canonical_record($record);
    $record['grade'] = snb027_historical_value($record['grade'] ?? null);
    if ($record['category'] === 'Actitudes') {
        $record['concept'] = 'Aptitudes · '.snb027_activity_name($record['concept'], 'Actitudes');
        $record['category'] = 'Aptitudes';
    }
    return $record;
}

/** Unrounded mean; round ONLY when presenting. No component may be missing. */
function snb028_avg(array $values, bool $legacyRoundUp = false): ?float {
    if (!$values) return null;
    $valid = [];
    foreach ($values as $value) {
        $v = snb027_historical_value($value);
        if ($v === null) return null;
        $valid[] = $v;
    }
    return array_sum($valid) / count($valid);
}
function snb027_display_grade(?float $value): ?float {
    // Decimal presentation must not inflate a result. Epsilon corrects binary representation only.
    return $value === null ? null : floor($value*100 + 1e-10)/100;
}
function snb027_display_cells(array $cells): array {
    return array_map('snb027_display_grade', $cells);
}

/** The raw cells remain precise, including for recovery eligibility. */
function snb028_row(array $records): array {
    $records = array_map('snb027_canonical_record', $records);
    $cats = ['Actitudes', 'Responsabilidades', 'Trabajos Prácticos'];
    $out = []; $finals = [];
    foreach ([1,2,3] as $i) {
        $period = $i.'° Trimestre'; $components = [];
        foreach ($cats as $category) {
            $grades = [];
            foreach ($records as $r) {
                if (($r['period'] ?? '') !== $period || $r['category'] !== $category) continue;
                $v = snb027_historical_value($r['grade'] ?? null);
                if ($v !== null) $grades[] = $v;
            }
            $components[] = snb028_avg($grades);
        }
        $exam = null; $recovery = null;
        foreach ($records as $r) {
            if ($r['category'] !== 'Oficial') continue;
            $v = snb027_historical_value($r['grade'] ?? null);
            if ($v === null) continue;
            if (($r['period'] ?? '') === $period) $exam = $v;
            if (($r['period'] ?? '') === 'Recuperación '.$period) $recovery = $v;
        }
        $initial = snb028_avg([...$components, $exam]);
        if ($initial === null || $initial >= 6) $recovery = null;
        $final = $initial === null ? null : ($initial >= 6 || $recovery === null ? $initial : max($exam, $recovery));
        $out = [...$out, ...$components, $exam, $recovery, $final];
        $finals[] = $final;
    }
    $extra = [];
    foreach (['Diciembre','Febrero'] as $period) {
        $parts = [];
        foreach (['Oral','Escrita'] as $concept) {
            $v = null;
            foreach ($records as $r) {
                if ($r['category'] === 'Oficial' && ($r['period'] ?? '') === 'Recuperación '.$period && ($r['concept'] ?? '') === $concept) {
                    $valid = snb027_historical_value($r['grade'] ?? null);
                    if ($valid !== null) $v = $valid;
                }
            }
            $parts[] = $v;
        }
        $parts[] = snb028_avg($parts);
        $extra[] = $parts;
        $out = [...$out, ...$parts];
    }
    $annual = snb028_avg($finals); $d = $extra[0][2]; $f = $extra[1][2]; $end = null;
    if ($annual !== null) {
        if (min($finals) >= 6) $end = $annual;
        elseif ($d !== null && $d >= 6) $end = $d;
        elseif ($d !== null && $f !== null) $end = snb028_avg([$d,$f]); // preserve institutional February rule
    }
    $out[] = $end;
    return $out;
}
function snb027_recovery_allowed(array $cells, string $period): bool {
    if (preg_match('/^Recuperación ([123])° Trimestre$/u', $period, $match)) {
        $initial = snb028_avg(array_slice($cells, ((int)$match[1]-1)*6, 4));
        return $initial !== null && $initial < 6;
    }
    $finals = [$cells[5] ?? null, $cells[11] ?? null, $cells[17] ?? null];
    if ($period === 'Recuperación Diciembre') return !in_array(null, $finals, true) && min($finals) < 6;
    if ($period === 'Recuperación Febrero') return ($cells[20] ?? null) !== null && $cells[20] < 6 && !in_array(null, $finals, true) && min($finals) < 6;
    return true;
}
