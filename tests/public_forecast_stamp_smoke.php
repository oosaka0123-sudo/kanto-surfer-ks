<?php
declare(strict_types=1);
// Regression: every public payload of one build must carry the same generated_at.
// render_model_rankings.cjs drops spots whose generated_at differs from the first one, so a
// per-spot clock read that crossed a second boundary held both BEST9 rankings and blocked deploys.
// The input is padded with extra spots so one build takes longer than a second.
$root = dirname(__DIR__);
$spotIds = ['kugenuma', 'yuigahama', 'oarai_onuki', 'kashima_hirai', 'katakai', 'ichinomiya', 'taito', 'onjuku', 'kamogawa_maruki'];
$tz = new DateTimeZone('Asia/Tokyo');
$start = (new DateTimeImmutable('today', $tz))->modify('-1 day');
$hours = [];
for ($i = 0; $i < 24 * 11; $i++) {
    $t = $start->modify("+$i hour")->format('Y-m-d\TH:i');
    $hours[] = [
        'time' => $t,
        'marine' => ['wave_height' => 0.8, 'wave_direction' => 120.0, 'swell_wave_direction' => 120.0, 'swell_wave_peak_period' => 8.0],
        'weather_land' => ['weather_code' => 1, 'wind_speed_10m' => 3.0, 'wind_direction_10m' => 0.0, 'temperature_2m' => 10.0, 'wind_gusts_10m' => 5.0],
    ];
}
$spots = [];
foreach ($spotIds as $id) $spots[$id] = ['spot' => ['id' => $id, 'display_name' => $id, 'region' => 'test'], 'hours' => $hours];
for ($n = 0; $n < 400; $n++) $spots["pad_$n"] = ['spot' => ['id' => "pad_$n"], 'hours' => $hours];
$dir = sys_get_temp_dir() . '/kanto-stamp-' . getmypid();
@mkdir($dir . '/out', 0777, true);
@mkdir($dir . '/validation', 0777, true);
file_put_contents($dir . '/in.json', json_encode(['timezone' => 'Asia/Tokyo', 'source_generated_at' => gmdate('c'), 'spots' => $spots]));
$t0 = microtime(true);
$cmd = 'php ' . escapeshellarg($root . '/scripts/build_public_forecast.php') . ' --input=' . escapeshellarg($dir . '/in.json')
    . ' --output-dir=' . escapeshellarg($dir . '/out') . ' --validation-dir=' . escapeshellarg($dir . '/validation') . ' 2>&1';
exec($cmd, $output, $code);
$elapsed = microtime(true) - $t0;
if ($code !== 0) throw new RuntimeException("build_public_forecast failed:\n" . implode("\n", $output));
$stamps = [];
foreach (glob($dir . '/out/*.json') as $file) {
    $stamps[basename($file)] = json_decode((string)file_get_contents($file), true)['generated_at'] ?? null;
}
$unique = array_values(array_unique($stamps));
array_map('unlink', glob($dir . '/out/*.json'));
@unlink($dir . '/in.json');
if (count($stamps) !== count($spots) + 1) throw new RuntimeException('Expected ' . (count($spots) + 1) . ' payloads, got ' . count($stamps));
if (count($unique) !== 1 || !is_string($unique[0])) throw new RuntimeException('generated_at differs inside one build: ' . implode(', ', $unique));
printf("PASS public forecast: one generated_at across %d payloads (build took %.1fs)\n", count($stamps), $elapsed);
