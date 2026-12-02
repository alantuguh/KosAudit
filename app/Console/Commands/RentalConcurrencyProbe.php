<?php

namespace App\Console\Commands;

use App\Enums\RentalStatus;
use App\Enums\RoomStatus;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class RentalConcurrencyProbe extends Command
{
    protected $signature = 'test:rental-concurrency
        {--worker : Jalankan proses pekerja internal}
        {--token= : Identitas unik uji}
        {--label= : Penanda pekerja A/B}
        {--room=102 : Nomor kamar pengujian}';

    protected $description = 'Uji dua proses pembuatan kontrak pada MySQL kosaudit_test';

    private const START_DATE = '2030-04-01';
    private const END_DATE = '2030-04-07';

    public function handle(): int
    {
        // Jalankan hanya dengan --env=testing, pada DB khusus pengujian.
        if (
            ! app()->environment('testing') ||
            DB::connection()->getDriverName() !== 'mysql' ||
            DB::selectOne('SELECT DATABASE() AS db')->db !== 'kosaudit_test'
        ) {
            $this->error('DIBATALKAN: harus MySQL kosaudit_test dalam APP_ENV=testing.');
            return self::FAILURE;
        }

        return $this->option('worker') ? $this->runWorker() : $this->runProbe();
    }

    private function runWorker(): int
    {
        $token = (string) $this->option('token');
        $label = (string) $this->option('label');
        if (! preg_match('/^[a-f0-9]{16}$/', $token) || ! in_array($label, ['A', 'B'], true)) {
            $this->error('Argumen worker tidak valid.');
            return self::FAILURE;
        }

        $room = Room::where('room_number', $this->option('room'))->firstOrFail();
        $owner = User::owners()->firstOrFail();
        $tenant = User::tenants()->firstOrFail();
        $marker = $this->marker($token, $label);

        if (file_put_contents($marker, 'ready') === false) {
            $this->error('Tidak dapat membuat marker sinkronisasi.');
            return self::FAILURE;
        }

        try {
            app(RentalService::class)->createScheduled($owner, [
                'tenant_id' => $tenant->id,
                'room_id' => $room->id,
                'start_date' => self::START_DATE,
                'end_date' => self::END_DATE,
                'deposit_amount' => 500000,
                'notes' => 'RACE_PROBE:' . $token,
            ]);
            $this->line('RESULT=CREATED');
            return self::SUCCESS;
        } catch (ValidationException $e) {
            if (isset($e->errors()['room_id'])) {
                $this->line('RESULT=REJECTED');
                return self::SUCCESS;
            }
            $this->error('RESULT=ERROR ' . json_encode($e->errors()));
            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('RESULT=ERROR ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    private function runProbe(): int
    {
        $roomNumber = (string) $this->option('room');
        $room = Room::where('room_number', $roomNumber)->firstOrFail();
        if ($room->status !== RoomStatus::Available) {
            $this->error("Kamar {$roomNumber} bukan kamar kosong.");
            return self::FAILURE;
        }

        $hasConflict = Rental::where('room_id', $room->id)
            ->where(function ($query) {
                $query->where('status', RentalStatus::Active->value)
                    ->orWhere(function ($q) {
                        $q->where('status', RentalStatus::Scheduled->value)
                            ->where('start_date', '<=', self::END_DATE)
                            ->where(function ($dates) {
                                $dates->whereNull('end_date')
                                    ->orWhere('end_date', '>=', self::START_DATE);
                            });
                    });
            })->exists();

        if ($hasConflict) {
            $this->error('Periode uji sudah digunakan. Pilih kamar kosong lain lewat --room=...');
            return self::FAILURE;
        }

        $token = bin2hex(random_bytes(8));
        $tag = 'RACE_PROBE:' . $token;
        $processes = [];
        $roomLocked = false;

        try {
            try {
                DB::beginTransaction();
                $roomLocked = true;
                Room::whereKey($room->id)->lockForUpdate()->firstOrFail();

                foreach (['A', 'B'] as $label) {
                    $process = new Process([
                        PHP_BINARY, base_path('artisan'), '--env=testing',
                        'test:rental-concurrency', '--worker',
                        '--token=' . $token, '--label=' . $label,
                        '--room=' . $roomNumber,
                    ], base_path());
                    $process->setTimeout(20);
                    $process->start();
                    $processes[$label] = $process;
                }

                $deadline = microtime(true) + 12;
                do {
                    $ready = file_exists($this->marker($token, 'A'))
                        && file_exists($this->marker($token, 'B'));
                    if ($ready) {
                        break;
                    }
                    usleep(50000);
                } while (microtime(true) < $deadline);

                if (! $ready) {
                    $this->error('Worker tidak siap. Pemeriksaan dihentikan.');
                    return self::FAILURE;
                }

                // Keduanya sudah siap dan menunggu lock kamar yang ditahan parent.
                usleep(500000);
            } finally {
                if ($roomLocked) {
                    DB::rollBack(); // melepas lock, tidak mengubah kamar
                }
            }

            $outcomes = [];
            foreach ($processes as $label => $process) {
                $process->wait();
                $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
                $this->line("Worker {$label}: {$output}");
                if ($process->getExitCode() !== 0) {
                    return self::FAILURE;
                }
                $outcomes[$label] = str_contains($output, 'RESULT=CREATED')
                    ? 'CREATED'
                    : (str_contains($output, 'RESULT=REJECTED') ? 'REJECTED' : 'ERROR');
            }

            $count = Rental::where('notes', $tag)->count();
            $pass = count(array_filter($outcomes, fn ($status) => $status === 'CREATED')) === 1
                && count(array_filter($outcomes, fn ($status) => $status === 'REJECTED')) === 1
                && $count === 1;

            $this->line("Kontrak sementara tersimpan: {$count}");
            $this->line($pass ? 'PASS: 1 CREATED, 1 REJECTED.' : 'FAIL: hasil tidak sesuai.');
            return $pass ? self::SUCCESS : self::FAILURE;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->wait();
                }
            }
            Rental::where('notes', $tag)->delete(); // hanya record uji bertoken unik
            foreach (['A', 'B'] as $label) {
                @unlink($this->marker($token, $label));
            }
        }
    }

    private function marker(string $token, string $label): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . "kosaudit_race_{$token}_{$label}.ready";
    }
}
