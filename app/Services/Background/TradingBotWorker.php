<?php

namespace App\Services\Background;

use App\Models\TradingBotActivation;
use App\Models\TradingBotLog;
use App\Traits\ReferralBonusTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TradingBotWorker
{
    use ReferralBonusTrait;

    public const IDENTIFIER = 'trading_bots_engine';

    /**
     * Main trading bot worker.
     */
    public function execute(): void
    {
        if (!moduleEnabled('trading_bot_module')) {
            return;
        }

        // Initialize missing cycle data.
        $this->updateTodayCycleCount();

        // Credit all eligible profits before completing activations.
        $this->returnTodayProfit();

        // Complete expired activations after processing due profits.
        $this->updateCompletedActivations();

        if (function_exists('updateLastCronJob')) {
            updateLastCronJob(self::IDENTIFIER);
        }
    }

    /**
     * Convert JSON database values into arrays.
     */
    protected function toArray($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_object($value)) {
            return (array) $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Check whether today is one of the bot's configured trading days.
     */
    protected function isTradingDay($bot): bool
    {
        $tradingDays = $this->toArray($bot->trading_days ?? []);

        // Do not silently block bots that have no configured days.
        if (empty($tradingDays)) {
            return true;
        }

        return in_array(now()->format('l'), $tradingDays, true);
    }

    /**
     * Generate the internal daily return values.
     *
     * The formula is preserved from the original worker:
     *
     * profit = today_amount * today_amount_roi * leverage / 100
     *
     * This produces the configured daily percentage of activation capital.
     */
    protected function generateCycleData($activation, $bot): array
    {
        $capital = (float) $activation->amount;

        if ($capital <= 0) {
            throw new \RuntimeException(
                "Invalid activation amount for activation {$activation->id}"
            );
        }

        $min = (float) ($bot->daily_return_min ?? 0);
        $max = (float) ($bot->daily_return_max ?? 0);

        if ($max < $min) {
            throw new \RuntimeException(
                "Invalid daily return range for bot {$bot->id}"
            );
        }

        // Generate a random daily return within the bot's configured range.
        $dailyReturn = random_int(
            (int) round($min * 100),
            (int) round($max * 100)
        ) / 100;

        // Preserve the original trading amount calculation.
        $todayAmount = 0;
        $attempts = 0;

        while ($todayAmount < 30) {
            $todayAmount += $capital * random_int(1, 7) / 100;
            $attempts++;

            // Safety guard against an abnormal calculation.
            if ($attempts > 10000) {
                throw new \RuntimeException(
                    "Unable to generate trading amount for activation {$activation->id}"
                );
            }
        }

        $leverage = $bot->type === 'crypto'
            ? random_int(3, 10)
            : random_int(50, 500);

        if ($todayAmount <= 0 || $leverage <= 0) {
            throw new \RuntimeException(
                "Invalid cycle calculation for activation {$activation->id}"
            );
        }

        $todayAmountRoi = ($capital * $dailyReturn) / ($todayAmount * $leverage);

        return [
            'today_roi' => (string) $dailyReturn,
            'today_amount' => (string) $todayAmount,
            'today_amount_roi' => (string) $todayAmountRoi,
            'leverage' => $leverage,
            'today_cycle_reset_at' => now()->addHours(24)->timestamp,
        ];
    }

    /**
     * Initialize cycle values for active activations.
     *
     * Existing cycle values and payout schedules are not overwritten.
     */
    protected function updateTodayCycleCount(): void
    {
        TradingBotActivation::with('bot')
            ->where('status', 'active')
            ->chunkById(100, function ($activations) {
                foreach ($activations as $activation) {
                    try {
                        if (!$activation->bot) {
                            continue;
                        }

                        $hasCycleData =
                            $activation->today_roi !== null &&
                            $activation->today_amount !== null &&
                            $activation->today_amount_roi !== null &&
                            $activation->leverage !== null;

                        if ($hasCycleData && !empty($activation->next_profit_date)) {
                            continue;
                        }

                        DB::transaction(function () use ($activation) {
                            $locked = TradingBotActivation::whereKey($activation->id)
                                ->lockForUpdate()
                                ->first();

                            if (!$locked || $locked->status !== 'active') {
                                return;
                            }

                            $bot = $locked->bot;

                            if (!$bot) {
                                return;
                            }

                            $hasCycleData =
                                $locked->today_roi !== null &&
                                $locked->today_amount !== null &&
                                $locked->today_amount_roi !== null &&
                                $locked->leverage !== null;

                            if (!$hasCycleData) {
                                $cycleData = $this->generateCycleData($locked, $bot);

                                foreach ($cycleData as $key => $value) {
                                    $locked->{$key} = $value;
                                }
                            }

                            // Only initialize the first payout date.
                            // Never reset an existing payout schedule here.
                            if (empty($locked->next_profit_date)) {
                                $locked->next_profit_date = now()
                                    ->addHours(24)
                                    ->timestamp;
                            }

                            if (empty($locked->today_cycle_reset_at)) {
                                $locked->today_cycle_reset_at = now()
                                    ->addHours(24)
                                    ->timestamp;
                            }

                            $locked->save();
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            "Trading Bot Cycle Initialization Error [Activation: {$activation->id}]: " .
                            $e->getMessage(),
                            ['activation_id' => $activation->id]
                        );
                    }
                }
            });
    }

    /**
     * Credit profits for activations whose payout time has arrived.
     *
     * No external market API is required.
     */
    protected function returnTodayProfit(): void
    {
        TradingBotActivation::where('status', 'active')
            ->whereNotNull('next_profit_date')
            ->where('next_profit_date', '<=', now()->timestamp)
            ->chunkById(100, function ($activations) {
                foreach ($activations as $activation) {
                    try {
                        $this->processProfit($activation->id);
                    } catch (\Throwable $e) {
                        Log::error(
                            "Profit Distribution Error [Activation: {$activation->id}]: " .
                            $e->getMessage(),
                            ['activation_id' => $activation->id]
                        );
                    }
                }
            });
    }

    /**
     * Process one due profit payment.
     */
    protected function processProfit(int $activationId): void
    {
        DB::transaction(function () use ($activationId) {
            $activation = TradingBotActivation::whereKey($activationId)
                ->lockForUpdate()
                ->first();

            if (!$activation || $activation->status !== 'active') {
                return;
            }

            $now = now()->timestamp;

            // Recheck the schedule inside the database transaction.
            if (
                empty($activation->next_profit_date) ||
                (int) $activation->next_profit_date > $now
            ) {
                return;
            }

            $bot = $activation->bot;

            if (!$bot) {
                return;
            }

            // Only pay on configured trading days.
            // If today is not an eligible day, leave the payout pending.
            if (!$this->isTradingDay($bot)) {
                return;
            }

            // Ensure cycle values exist before calculating profit.
            if (
                $activation->today_roi === null ||
                $activation->today_amount === null ||
                $activation->today_amount_roi === null ||
                $activation->leverage === null
            ) {
                $cycleData = $this->generateCycleData($activation, $bot);

                foreach ($cycleData as $key => $value) {
                    $activation->{$key} = $value;
                }

                $activation->save();
            }

            $user = $activation->user;

            if (!$user) {
                return;
            }

            // Lock the user's balance row to prevent concurrent balance updates.
            $user = $user->newQuery()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->first();

            if (!$user) {
                return;
            }

            $amount = (float) $activation->today_amount;
            $profitPercentage = (float) $activation->today_amount_roi;
            $leverage = (float) $activation->leverage;

            if ($amount <= 0 || $leverage <= 0 || $profitPercentage < 0) {
                throw new \RuntimeException(
                    "Invalid profit calculation for activation {$activation->id}"
                );
            }

            // Original profit formula preserved.
            $profit = ($amount * $profitPercentage * $leverage) / 100;

            if (!is_finite($profit) || $profit < 0) {
                throw new \RuntimeException(
                    "Invalid calculated profit for activation {$activation->id}"
                );
            }

            /*
             * The formula above is mathematically equivalent to:
             *
             * activation amount * daily return percentage / 100
             *
             * Therefore the expected daily return is credited without
             * needing current market prices or an external API.
             */

            $profit = (string) $profit;

            // Credit the user's balance.
            $user->balance = (float) $user->balance + (float) $profit;
            $user->save();

            // Referral bonus on the credited profit.
            try {
                $this->giveReferralBonus($user, $profit);
            } catch (\Throwable $e) {
                Log::error(
                    'Trading Bot Referral Bonus Error: ' . $e->getMessage(),
                    ['activation_id' => $activation->id]
                );
            }

            // Record the profit transaction.
            $ref = 'BOT-PR-' . strtoupper(Str::random(10));

            $desc = __('Trading profit from :bot', [
                'bot' => $bot->name,
            ], $user->lang);

            recordTransaction(
                $user,
                $profit,
                getSetting('currency'),
                $profit,
                getSetting('currency'),
                1,
                'credit',
                'completed',
                $ref,
                $desc,
                (string) $user->balance
            );

            // Select a configured trading pair for the internal trading log.
            $tradingPairs = $this->toArray($bot->traded_pairs ?? []);

            $tradingPair = !empty($tradingPairs)
                ? $tradingPairs[array_rand($tradingPairs)]
                : 'INTERNAL';

            $exchanges = $this->toArray($bot->exchanges ?? []);

            $exchange = $bot->type === 'crypto'
                ? (!empty($exchanges)
                    ? $exchanges[array_rand($exchanges)]
                    : 'INTERNAL')
                : null;

            $direction = $bot->type === 'crypto' ? 'long' : 'buy';

            /*
             * exit_price is set to 0 because no live market price is
             * requested or fetched in this API-free implementation.
             *
             * The existing TradingBotLog database columns are preserved.
             */
            TradingBotLog::create([
                'user_id' => $user->id,
                'trading_bot_activation_id' => $activation->id,
                'trading_pair' => $tradingPair,
                'exchange' => $exchange,
                'type' => $bot->type,
                'amount' => $amount,
                'profit' => $profit,
                'profit_percentage' => $profitPercentage,
                'exit_time' => $activation->next_profit_date,
                'exit_price' => 0,
                'direction' => $direction,
                'leverage' => $leverage,
            ]);

            // Update total returned profit.
            $activation->returned_profit =
                (float) $activation->returned_profit + (float) $profit;

            // Record the time of this successful payout.
            $activation->last_profit_date = $now;

            // Schedule the next payout exactly 24 hours later.
            $nextProfitDate = $now + (24 * 60 * 60);

            $activation->next_profit_date = $nextProfitDate;
            $activation->today_cycle_reset_at = $nextProfitDate;

            // Generate the next cycle's expected return.
            $cycleData = $this->generateCycleData($activation, $bot);

            foreach ($cycleData as $key => $value) {
                $activation->{$key} = $value;
            }

            // Restore the exact 24-hour payout schedule.
            $activation->next_profit_date = $nextProfitDate;
            $activation->today_cycle_reset_at = $nextProfitDate;

            $activation->save();

            // Notify the user.
            $title = 'Trading Profit Distributed';

            $message = __(
                'Your trade :bot has generated a profit of :profit today.',
                [
                    'bot' => $bot->name,
                    'profit' => showAmount($profit),
                ],
                $user->lang
            );

            recordNotificationMessage($user, $title, $message);
        });
    }

    /**
     * Complete activations whose scheduled duration has expired.
     *
     * If a profit was scheduled on or before the activation's end date
     * but has not yet been credited, completion is postponed.
     */
    protected function updateCompletedActivations(): void
    {
        TradingBotActivation::where('status', 'active')
            ->where('end_date', '<', now()->timestamp)
            ->chunkById(100, function ($activations) {
                foreach ($activations as $activation) {
                    try {
                        DB::transaction(function () use ($activation) {
                            $locked = TradingBotActivation::whereKey($activation->id)
                                ->lockForUpdate()
                                ->first();

                            if (!$locked || $locked->status !== 'active') {
                                return;
                            }

                            $now = now()->timestamp;

                            if ((int) $locked->end_date >= $now) {
                                return;
                            }

                            /*
                             * Do not complete while a payout scheduled
                             * on or before the end date remains outstanding.
                             */
                            $nextProfitDate = (int) ($locked->next_profit_date ?? 0);
                            $lastProfitDate = (int) ($locked->last_profit_date ?? 0);
                            $endDate = (int) $locked->end_date;

                            if (
                                $nextProfitDate > 0 &&
                                $nextProfitDate <= $endDate &&
                                $lastProfitDate < $nextProfitDate
                            ) {
                                return;
                            }

                            $bot = $locked->bot;
                            $user = $locked->user;

                            if (!$bot || !$user) {
                                return;
                            }

                            $user = $user->newQuery()
                                ->whereKey($user->id)
                                ->lockForUpdate()
                                ->first();

                            if (!$user) {
                                return;
                            }

                            // Return principal capital if enabled.
                            if ($bot->is_capital_returned) {
                                $user->balance =
                                    (float) $user->balance + (float) $locked->amount;

                                $user->save();

                                $ref = 'BOT-CAP-' . strtoupper(Str::random(10));

                                $desc = __(
                                    'Capital return from completed bot :bot',
                                    ['bot' => $bot->name],
                                    $user->lang
                                );

                                recordTransaction(
                                    $user,
                                    (string) $locked->amount,
                                    getSetting('currency'),
                                    (string) $locked->amount,
                                    getSetting('currency'),
                                    1,
                                    'credit',
                                    'completed',
                                    $ref,
                                    $desc,
                                    (string) $user->balance
                                );
                            }

                            // Mark the activation as completed.
                            $locked->status = 'completed';
                            $locked->save();

                            // Notify the user.
                            $title = 'TBC Trading Completed';

                            if ($bot->is_capital_returned) {
                                $message = __(
                                    'Your trading bot :bot_name has completed its scheduled run. Your capital of :amount has been returned to your balance. Total profit earned: :profit',
                                    [
                                        'bot_name' => $bot->name,
                                        'amount' => showAmount($locked->amount),
                                        'profit' => showAmount($locked->returned_profit),
                                    ],
                                    $user->lang
                                );
                            } else {
                                $message = __(
                                    'Your TBC trading :bot_name has completed its scheduled run. Total return: :profit',
                                    [
                                        'bot_name' => $bot->name,
                                        'profit' => showAmount($locked->returned_profit),
                                    ],
                                    $user->lang
                                );
                            }

                            recordNotificationMessage($user, $title, $message);
                        });
                    } catch (\Throwable $e) {
                        Log::error(
                            "TBC Trade Completion Error [Activation: {$activation->id}]: " .
                            $e->getMessage(),
                            ['activation_id' => $activation->id]
                        );
                    }
                }
            });
    }
}
