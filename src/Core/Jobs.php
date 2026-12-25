<?php
/**
 * Jobs: the resumable job runner (CORE C5, SPEC §9, §10).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

use Throwable;

/**
 * Runs a job in steps. Each step stops at the job's time limit or batch size, saves its place in the option
 * perfconv_run after every call, and schedules the next step. One job of each name runs at a time.
 */
final class Jobs {

	public const OPTION = 'perfconv_run';
	public const HOOK   = 'perfconv_job_step';

	private const DEFAULT_TIME = 20;
	private const MAX_BATCH    = 50;
	private const MAX_FAILURES = 3;
	private const LOCK_PREFIX  = 'perfconv_lock_';

	/**
	 * Registered jobs by name.
	 *
	 * @var array<string, array{batch:int, time_limit:int, callback:callable}>
	 */
	private static array $jobs = array();

	/**
	 * Hooks the step action. Called once from Plugin::boot().
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run_step' ) );
	}

	/**
	 * Registers a job. The callback takes ( $cursor, $args ) and returns
	 * array( 'cursor' => mixed, 'done' => int, 'skipped' => int, 'finished' => bool ).
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $job  batch, time_limit and callback.
	 */
	public static function register( string $name, array $job ): void {
		self::$jobs[ $name ] = array(
			'batch'      => max( 1, min( self::MAX_BATCH, (int) ( $job['batch'] ?? self::MAX_BATCH ) ) ),
			'time_limit' => max( 1, (int) ( $job['time_limit'] ?? self::DEFAULT_TIME ) ),
			'callback'   => $job['callback'],
		);
	}

	/**
	 * Starts a job and schedules its first step. If one of that name is already running, it is left alone.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args Arguments passed to every callback call. An optional "total" is shown in status().
	 * @return string The run id.
	 */
	public static function start( string $name, array $args = array() ): string {
		$current = self::read( $name );
		if ( in_array( $current['state'], array( 'running', 'cancelling' ), true ) ) {
			return $current['id'];
		}
		$now = time();
		self::write(
			$name,
			array(
				'id'       => wp_generate_uuid4(),
				'state'    => 'running',
				'args'     => $args,
				'cursor'   => null,
				'done'     => 0,
				'skipped'  => 0,
				'total'    => (int) ( $args['total'] ?? 0 ),
				'failures' => 0,
				'started'  => $now,
				'updated'  => $now,
			)
		);
		self::schedule( $name );
		return self::read( $name )['id'];
	}

	/**
	 * The state of a job.
	 *
	 * @param string $name Job name.
	 * @return array{state:string, cursor:mixed, done:int, skipped:int, total:int, started:int, updated:int}
	 */
	public static function status( string $name ): array {
		$s = self::read( $name );
		return array(
			'state'   => $s['state'],
			'cursor'  => $s['cursor'],
			'done'    => $s['done'],
			'skipped' => $s['skipped'],
			'total'   => $s['total'],
			'started' => $s['started'],
			'updated' => $s['updated'],
		);
	}

	/**
	 * Asks a running job to stop. The item in hand finishes first.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		$s = self::read( $name );
		if ( 'running' === $s['state'] ) {
			$s['state']   = 'cancelling';
			$s['updated'] = time();
			self::write( $name, $s );
		}
	}

	/**
	 * Runs one step: calls the job until it finishes, the time limit or the batch size is reached.
	 *
	 * @param string $name Job name.
	 */
	public static function run_step( string $name ): void {
		if ( ! isset( self::$jobs[ $name ] ) || ! in_array( self::read( $name )['state'], array( 'running', 'cancelling' ), true ) ) {
			return;
		}
		$job = self::$jobs[ $name ];
		if ( ! self::lock( $name, $job['time_limit'] ) ) {
			return;
		}
		try {
			$again = self::loop( $name, $job );
		} finally {
			delete_option( self::LOCK_PREFIX . $name );
		}
		if ( $again ) {
			self::schedule( $name );
		}
	}

	/**
	 * Schedules a step for every job left running or cancelling, so a paused run carries on (SPEC §14).
	 */
	public static function resume(): void {
		$runs = get_option( self::OPTION, array() );
		foreach ( is_array( $runs ) ? array_keys( $runs ) : array() as $name ) {
			if ( in_array( self::read( (string) $name )['state'], array( 'running', 'cancelling' ), true ) ) {
				self::schedule( (string) $name );
			}
		}
	}

	/**
	 * The calls of one step. Returns whether another step is needed.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $job  The registered job.
	 */
	private static function loop( string $name, array $job ): bool {
		$began = microtime( true );
		for ( $calls = 0; $calls < $job['batch']; $calls++ ) {
			$s = self::read( $name );
			if ( 'cancelling' === $s['state'] ) {
				return self::finish( $name, $s, 'cancelled' );
			}
			if ( 'running' !== $s['state'] ) {
				return false;
			}
			try {
				$result = (array) call_user_func( $job['callback'], $s['cursor'], $s['args'] );
			} catch ( Throwable $e ) {
				return self::failed( $name, $s, $e );
			}
			// Re-read: a cancel saved during the callback must not be overwritten by this state.
			$cursor        = $result['cursor'] ?? $s['cursor'];
			$s             = self::read( $name );
			$s['cursor']   = $cursor;
			$s['done']    += (int) ( $result['done'] ?? 0 );
			$s['skipped'] += (int) ( $result['skipped'] ?? 0 );
			$s['failures'] = 0;
			$s['updated']  = time();
			self::write( $name, $s );
			if ( ! empty( $result['finished'] ) ) {
				return self::finish( $name, $s, 'done' );
			}
			if ( microtime( true ) - $began >= $job['time_limit'] ) {
				break;
			}
		}
		// A cancel that arrived during the last call is honoured at the next step.
		return true;
	}

	/**
	 * A callback threw. The cursor was saved after the last good call, so a retry resumes there. After three
	 * failures in a row the job stops, so it cannot loop forever on one bad item, and the event log says
	 * which job stopped, where and why (SPEC §6, no silent failure). A retry that then succeeds logs nothing.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $s    State.
	 * @param Throwable            $e    What was thrown.
	 */
	private static function failed( string $name, array $s, Throwable $e ): bool {
		++$s['failures'];
		if ( $s['failures'] >= self::MAX_FAILURES ) {
			Events::failure(
				'job',
				sprintf( 'Job %1$s stopped after %2$d failures in a row at cursor %3$s: %4$s', $name, $s['failures'], (string) wp_json_encode( $s['cursor'] ), $e->getMessage() ),
				array( 'code' => 'job_exception' )
			);
			return self::finish( $name, $s, 'cancelled' );
		}
		$s['updated'] = time();
		self::write( $name, $s );
		return true;
	}

	/**
	 * Saves a final state. Returns false: no further step.
	 *
	 * @param string               $name  Job name.
	 * @param array<string, mixed> $s     State.
	 * @param string               $state done or cancelled.
	 */
	private static function finish( string $name, array $s, string $state ): bool {
		$s['state']   = $state;
		$s['updated'] = time();
		self::write( $name, $s );
		return false;
	}

	/**
	 * Takes the lock with add_option, which is atomic without an object cache. A lock past its time is taken over.
	 *
	 * @param string $name       Job name.
	 * @param int    $time_limit Seconds one step may take.
	 */
	private static function lock( string $name, int $time_limit ): bool {
		$key = self::LOCK_PREFIX . $name;
		if ( add_option( $key, time() + $time_limit + 10, '', false ) ) {
			return true;
		}
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( (int) get_option( $key, 0 ) >= time() ) {
			return false;
		}
		delete_option( $key );
		return (bool) add_option( $key, time() + $time_limit + 10, '', false );
	}

	/**
	 * Queues the next step: Action Scheduler when it is loaded, otherwise WP-Cron.
	 *
	 * @param string $name Job name.
	 */
	private static function schedule( string $name ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( self::HOOK, array( $name ), 'perfconv' ) ) {
				as_enqueue_async_action( self::HOOK, array( $name ), 'perfconv' );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK, array( $name ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( $name ) );
		}
	}

	/**
	 * One job's saved state, with defaults.
	 *
	 * @param string $name Job name.
	 * @return array<string, mixed>
	 */
	private static function read( string $name ): array {
		wp_cache_delete( self::OPTION, 'options' ); // A cancel may have been saved by another request.
		$runs = get_option( self::OPTION, array() );
		$s    = is_array( $runs ) && isset( $runs[ $name ] ) && is_array( $runs[ $name ] ) ? $runs[ $name ] : array();
		return array_merge(
			array(
				'id'       => '',
				'state'    => 'idle',
				'args'     => array(),
				'cursor'   => null,
				'done'     => 0,
				'skipped'  => 0,
				'total'    => 0,
				'failures' => 0,
				'started'  => 0,
				'updated'  => 0,
			),
			$s
		);
	}

	/**
	 * Saves one job's state. The option is not autoloaded.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $s    State.
	 */
	private static function write( string $name, array $s ): void {
		$runs          = get_option( self::OPTION, array() );
		$runs          = is_array( $runs ) ? $runs : array();
		$runs[ $name ] = $s;
		update_option( self::OPTION, $runs, false );
	}
}
