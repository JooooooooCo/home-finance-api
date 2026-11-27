<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class GenerateNotificationTokenCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:notification-token {email? : The email of the user} {--generate : Force generate a new token even if one already exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Display or generate a dedicated notification token for the Android companion app';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $email = $this->argument('email');
        $forceGenerate = $this->option('generate');

        if ($email) {
            $user = User::where('email', $email)->first();
        } else {
            $users = User::all();
            if ($users->isEmpty()) {
                $this->error('No users found in database.');
                return Command::FAILURE;
            }

            if ($users->count() === 1) {
                $user = $users->first();
            } else {
                $chosenEmail = $this->choice(
                    'Select a user:',
                    $users->pluck('email')->toArray()
                );
                $user = User::where('email', $chosenEmail)->first();
            }
        }

        if (!$user) {
            $this->error("User not found: {$email}");
            return Command::FAILURE;
        }

        if (empty($user->notification_token) || $forceGenerate) {
            $user->generateNotificationToken();
            $this->info("Generated new notification token for user: {$user->name} ({$user->email})");
        } else {
            $this->info("Current notification token for user: {$user->name} ({$user->email})");
        }

        $this->newLine();
        $this->line("==========================================================");
        $this->line("User:  <comment>{$user->name}</comment> (<comment>{$user->email}</comment>)");
        $this->line("Token: <info>{$user->notification_token}</info>");
        $this->line("==========================================================");
        $this->newLine();

        $this->line("Use this token in your Android Notify Redirect settings.");
        $this->line("Example curl test:");
        $this->comment(
            "curl -X POST http://168.75.101.135:8080/api/cashflow/notifications \\\n" .
            "  -H \"Authorization: Bearer {$user->notification_token}\" \\\n" .
            "  -H \"Content-Type: application/json\" \\\n" .
            "  -d '{\"packageName\":\"com.nu.bank\",\"appName\":\"Nubank\",\"title\":\"Pix recebido\",\"text\":\"R$ 50,00\",\"timestamp\":1728148800000}'"
        );

        return Command::SUCCESS;
    }
}
