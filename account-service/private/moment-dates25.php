<?php
declare(strict_types=1);

function momDatesQuestionId(mixed $id): bool {
    return is_string($id) && preg_match('/^dates-(?:00[1-9]|01[0-9]|02[0-5])$/D', $id) === 1;
}

function momDatesGenerate(string $id, string $birth, ?string $other, string $monthStart): array {
    if (!momDatesQuestionId($id) || !naCatalogDate($birth) || !naCatalogDate($monthStart)) {
        throw new InvalidArgumentException('INVALID_DATE_CALENDAR');
    }
    if ($id === 'dates-001' && (!is_string($other) || !naCatalogDate($other))) {
        throw new InvalidArgumentException('INVALID_DATE_CALENDAR');
    }

    $goodSets = [[1,3,6,8],[1,7],[4,8],[2,8],[5,7],[2,6],[1,3],[1,8],[1,8],[4,9],[1,6],[2,3],[2,6],[4,8],[4,8],[5,7],[1,4],[3,6],[6,9],[2,8],[1,3],[1,8],[1,7],[1,4],[4,7]];
    $badSets = [[5,7,9],[5,9],[5,9],[5,7],[4,9],[5,9],[2,7],[5,9],[2,9],[5,6],[3,5],[1,8],[5,7],[3,5],[3,5],[3,9],[5,9],[7,9],[1,8],[1,9],[4,5],[2,7],[5,9],[3,5],[5,9]];
    $index = (int)substr($id, -3) - 1;
    if (!isset($goodSets[$index], $badSets[$index])) throw new RuntimeException('DATE_THEME');

    $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Samara')))->format('Y-m-d');
    $first = new DateTimeImmutable(substr($monthStart, 0, 7).'-01', new DateTimeZone('Europe/Samara'));
    $days = [];

    for ($d = $first; $d->format('Y-m') === $first->format('Y-m'); $d = $d->modify('+1 day')) {
        $status = 'past';
        if ($d->format('Y-m-d') >= $today) {
            $iso = $d->format('Y-m-d');
            $personal = momWorkPeriods($birth, $iso)['day'];
            $general = momLoveR9(array_sum(array_map('intval', str_split($d->format('Ymd')))));
            $status = in_array($personal, $goodSets[$index], true) && in_array($general, $goodSets[$index], true)
                ? 'good'
                : (in_array($personal, $badSets[$index], true) && in_array($general, $badSets[$index], true) ? 'bad' : 'neutral');

            if ($id === 'dates-001') {
                $nums = [
                    momWorkPeriods($birth, $iso)['day'],
                    momWorkPeriods((string)$other, $iso)['day'],
                    momLoveR9(array_sum(array_map('intval', str_split($d->format('Ymd')))))
                ];
                $good = count(array_intersect($nums, [1,3,6,8]));
                $bad = count(array_intersect($nums, [5,7,9]));
                $status = $good === 3 ? 'good' : ($bad === 3 ? 'bad' : 'neutral');
            }
        }
        $days[] = [
            'day' => (int)$d->format('j'),
            'weekday' => (int)$d->format('N'),
            'status' => $status
        ];
    }

    return [
        'question_id' => $id,
        'month' => $first->format('Y-m'),
        'days' => $days
    ];
}

function momDatesMaterial(string $resource): array {
    if (!preg_match('/^moment:(dates-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D', $resource, $m)) {
        throw new RuntimeException('MATERIAL_NOT_READY');
    }
    $data = momDatesGenerate($m[1], $m[2], $m[3], $m[4]);
    return [
        'title' => 'Календарь подходящих дат',
        'sections' => [[
            'title' => 'Календарь подходящих дат',
            'paragraphs' => ['Календарь рассчитан для выбранного месяца.']
        ]],
        'calendar' => $data,
        'links' => [],
        'pdf_available' => false
    ];
}
