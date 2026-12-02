<?php
/**
 * SolveAll360 FMS — Working Calendar (coaching FMS method)
 *
 * Planned time of a step = the moment the previous step was actually done (its "actual") + the step's TAT,
 * counted in WORKING time only: inside office hours, on working days, skipping weekly-offs and holidays.
 * Example (10:00–19:00, Sunday off): a 4h step that becomes due at 17:30 on Saturday is planned for Monday 12:30.
 */

require_once __DIR__ . '/../config/db.php';

class FMS_Calendar {
    private static array $cache = [];

    /** Calendar of a company: ['offs' => [0..6], 'start' => minutes, 'end' => minutes, 'holidays' => ['Y-m-d' => title]]. */
    public static function get(int $companyId): array {
        if (isset(self::$cache[$companyId])) return self::$cache[$companyId];
        $row = FMS_DB::queryOne("SELECT week_offs, work_start, work_end FROM fms_calendar WHERE company_id = ? LIMIT 1", [$companyId]);
        $offs = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($row['week_offs'] ?? '0'))), static fn($d) => $d >= 0 && $d <= 6)));
        $start = self::toMinutes((string)($row['work_start'] ?? '10:00:00'));
        $end = self::toMinutes((string)($row['work_end'] ?? '19:00:00'));
        if ($end <= $start) { $start = 600; $end = 1140; }   // broken config: fall back to 10:00–19:00
        $hol = [];
        foreach (FMS_DB::query("SELECT holiday_date, title FROM fms_holidays WHERE company_id = ? AND holiday_date >= ? ORDER BY holiday_date", [$companyId, date('Y-m-d', strtotime('-400 days'))]) as $h) {
            $hol[$h['holiday_date']] = $h['title'];
        }
        if ($row === null && !$offs) $offs = [0];
        return self::$cache[$companyId] = ['offs' => $offs, 'start' => $start, 'end' => $end, 'holidays' => $hol];
    }

    public static function forget(int $companyId): void { unset(self::$cache[$companyId]); }

    public static function dayHours(int $companyId): float {
        $c = self::get($companyId);
        return ($c['end'] - $c['start']) / 60;
    }

    public static function isWorkingDay(int $companyId, DateTimeImmutable $d): bool {
        $c = self::get($companyId);
        if (in_array((int)$d->format('w'), $c['offs'], true)) return false;
        return !isset($c['holidays'][$d->format('Y-m-d')]);
    }

    /** TAT in working minutes for a node: 'hours' as given; 'days' = that many full working days. */
    public static function tatMinutes(int $companyId, $tat, string $unit = 'hours'): int {
        $tat = max(0, (float)$tat);
        return (int)round($unit === 'days' ? $tat * self::dayHours($companyId) * 60 : $tat * 60);
    }

    /** $from + $minutes of working time. */
    public static function addWorkingMinutes(int $companyId, DateTimeImmutable $from, int $minutes): DateTimeImmutable {
        $c = self::get($companyId);
        // No working day at all in the week: plain clock time, so nothing ever hangs
        if (count($c['offs']) >= 7) return $from->modify('+' . max(0, $minutes) . ' minutes');
        $t = $from;
        $left = max(0, $minutes);
        for ($guard = 0; $guard < 4000; $guard++) {
            $day = $t->setTime(0, 0);
            if (!self::isWorkingDay($companyId, $day)) { $t = $day->modify('+1 day')->setTime(intdiv($c['start'], 60), $c['start'] % 60); continue; }
            $dayStart = $day->setTime(intdiv($c['start'], 60), $c['start'] % 60);
            $dayEnd = $day->setTime(intdiv($c['end'], 60), $c['end'] % 60);
            if ($t < $dayStart) $t = $dayStart;
            if ($t >= $dayEnd) { $t = $day->modify('+1 day')->setTime(intdiv($c['start'], 60), $c['start'] % 60); continue; }
            $avail = (int)(($dayEnd->getTimestamp() - $t->getTimestamp()) / 60);
            if ($left <= $avail) return $t->modify('+' . $left . ' minutes');
            $left -= $avail;
            $t = $day->modify('+1 day')->setTime(intdiv($c['start'], 60), $c['start'] % 60);
        }
        return $from->modify('+' . $minutes . ' minutes');
    }

    /** Planned date-time of a step that starts now (the previous step's actual) with the given TAT. */
    public static function plan(int $companyId, $tat, string $unit = 'hours', ?DateTimeImmutable $base = null): string {
        $base = $base ?? new DateTimeImmutable('now');
        return self::addWorkingMinutes($companyId, $base, self::tatMinutes($companyId, $tat, $unit))->format('Y-m-d H:i:s');
    }

    private static function toMinutes(string $hms): int {
        [$h, $m] = array_map('intval', array_pad(explode(':', $hms), 2, 0));
        return max(0, min(1440, $h * 60 + $m));
    }
}
