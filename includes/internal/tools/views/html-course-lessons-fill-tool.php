<?php
/**
 * File containing the view of Course_Lessons_Fill_Tool.
 *
 * @package sensei
 *
 * @var string   $status      State of the fill.
 * @var string   $started     When the fill started.
 * @var string   $ended       When the fill finished.
 * @var int      $total       How many lessons there are.
 * @var int      $checked     How many lessons the fill has checked.
 * @var int      $updated     How many lessons the fill created, changed or removed the row of.
 * @var int      $failed      How many lessons the fill could not write the row of.
 * @var string[] $errors      Errors of the fill.
 * @var bool     $running     Whether the fill is waiting or running.
 * @var bool     $out_of_sync Whether the table has a different number of rows than the lessons that need one. Always false while the fill runs.
 */

// phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

?>
<?php if ( $running ) : ?>
<div class="notice notice-info inline">
	<p><?php esc_html_e( 'The fill is running in the background. Reload the page to see its progress.', 'sensei-lms' ); ?></p>
</div>
<?php endif; ?>
<?php if ( $out_of_sync ) : ?>
<div class="notice notice-warning inline">
	<p><?php esc_html_e( 'The table does not match the lessons. Run the fill again to fix it.', 'sensei-lms' ); ?></p>
</div>
<?php endif; ?>
<table class="form-table sensei-lms-tool-info" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e( 'Status', 'sensei-lms' ); ?></th>
		<td><?php echo esc_html( $status ); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Started', 'sensei-lms' ); ?></th>
		<td><?php echo esc_html( $started ); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Finished', 'sensei-lms' ); ?></th>
		<td><?php echo esc_html( $ended ); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Lessons', 'sensei-lms' ); ?></th>
		<td>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: Lessons checked, 2: All lessons, 3: Lessons whose row the fill created, changed or removed, 4: Lessons whose row it could not write. */
					__( '%1$s of %2$s checked, %3$s updated, %4$s failed', 'sensei-lms' ),
					number_format_i18n( $checked ),
					number_format_i18n( $total ),
					number_format_i18n( $updated ),
					number_format_i18n( $failed )
				)
			);
			?>
		</td>
	</tr>
	<?php if ( $errors ) : ?>
	<tr>
		<th scope="row"><?php esc_html_e( 'Errors', 'sensei-lms' ); ?></th>
		<td>
			<ul class="ul-disc">
				<?php foreach ( $errors as $fill_error ) : ?>
				<li><?php echo esc_html( $fill_error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</td>
	</tr>
	<?php endif; ?>
</table>
<form method="post" action="">
	<?php wp_nonce_field( \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::NONCE_ACTION, '_wpnonce', false ); ?>
	<input type="hidden" name="run-again" value="yes">
	<p class="submit">
		<input
			type="submit"
			class="button button-primary"
			name="submit"
			value="<?php esc_attr_e( 'Run again', 'sensei-lms' ); ?>"
			<?php disabled( $running ); ?>
		/>
	</p>
</form>
