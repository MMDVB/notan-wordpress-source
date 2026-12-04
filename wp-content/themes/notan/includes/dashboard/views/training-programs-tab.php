<?php
/**
 * Notan Dashboard Partial — Custom Sports Training Programs (Online & In-Person)
 *
 * بخش «برنامه‌های تمرینی من» متصل به سیستم اختصاصی دیتابیس نوتان و Tutor LMS:
 * - تب دوره‌های آنلاین: انتخاب رشته ← ماه ← هفته ← جلسه روزانه ← جدول حرکات و ذخیره تکمیل در DB + گزارش هفتگی
 * - تب دوره‌های حضوری: نام مربی، برنامه زمانی، نوار پیشرفت جلسات باقی‌مانده و ثبت حضور جلسه در DB
 *
 * @package Notan
 * @var array $data داده‌های کنترلر داشبورد.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$base_url             = $data['base_url'];
$training_mode        = $data['training_mode'];
$online_assignments   = $data['online_assignments'];
$inperson_assignments = $data['inperson_assignments'];
$selected_assignment  = $data['selected_assignment'];
$hierarchy            = $data['hierarchy'];
$selected_month       = $data['selected_month'];
$selected_week        = $data['selected_week'];
$selected_session     = $data['selected_session'];
$weekly_reports       = $data['weekly_reports'];

$online_mode_url   = add_query_arg( array( 'dash_tab' => 'training', 'mode' => 'online' ), $base_url );
$inperson_mode_url = add_query_arg( array( 'dash_tab' => 'training', 'mode' => 'in-person' ), $base_url );
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
	<div>
		<h2 class="text-xl font-extrabold text-ink-900"><?php esc_html_e( 'برنامه‌های تمرینی من', 'notan' ); ?></h2>
		<p class="text-xs sm:text-sm text-ink-600 mt-0.5">
			<?php esc_html_e( 'پیگیری جلسات حضوری باشگاه و اجرای برنامه روزانه دوره‌های آنلاین زیر نظر مربی', 'notan' ); ?>
		</p>
	</div>

	<div class="inline-flex items-center gap-1 p-1 bg-mist-100 rounded-lg border border-mist-200 self-start">
		<a
			href="<?php echo esc_url( $online_mode_url ); ?>"
			class="px-4 py-2 text-xs sm:text-sm font-semibold rounded-md transition-colors whitespace-nowrap shrink-0 <?php echo ( 'online' === $training_mode ) ? 'bg-ink-900 text-mist-50' : 'text-ink-700 hover:text-ink-900'; ?>"
		>
			<?php echo esc_html( sprintf( 'برنامه آنلاین (%s)', notan_persian_digits( count( $online_assignments ) ) ) ); ?>
		</a>
		<a
			href="<?php echo esc_url( $inperson_mode_url ); ?>"
			class="px-4 py-2 text-xs sm:text-sm font-semibold rounded-md transition-colors whitespace-nowrap shrink-0 <?php echo ( 'in-person' === $training_mode ) ? 'bg-ink-900 text-mist-50' : 'text-ink-700 hover:text-ink-900'; ?>"
		>
			<?php echo esc_html( sprintf( 'دوره‌های حضوری (%s)', notan_persian_digits( count( $inperson_assignments ) ) ) ); ?>
		</a>
	</div>
</div>

<?php if ( 'in-person' === $training_mode ) : ?>
	<?php if ( ! empty( $inperson_assignments ) ) : ?>
		<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
			<?php foreach ( $inperson_assignments as $item ) : ?>
				<article class="bg-white border border-mist-200 rounded-xl p-6 flex flex-col justify-between gap-6" data-inperson-card="<?php echo esc_attr( $item['id'] ); ?>">
					<div>
						<div class="flex items-center justify-between gap-2 text-xs text-ink-700 mb-2">
							<span class="font-semibold text-brand-600">
								<?php echo esc_html( sprintf( '%s · دوره حضوری فعال', $item['sport_name'] ) ); ?>
							</span>
							<span class="tabular-nums" data-checkin-date>
								<?php echo esc_html( sprintf( 'آخرین حضور: %s', $item['last_checkin_jalali'] ) ); ?>
							</span>
						</div>
						<h3 class="text-lg font-bold text-ink-900 mb-2"><?php echo esc_html( $item['plan_title'] ); ?></h3>
						<div class="space-y-1.5 text-sm text-ink-700">
							<div>
								<?php esc_html_e( 'مربی مسئول:', 'notan' ); ?>
								<strong class="text-ink-900"><?php echo esc_html( $item['coach_name'] ); ?></strong>
							</div>
							<?php if ( ! empty( $item['schedule_text'] ) ) : ?>
								<div class="tabular-nums">
									<?php echo esc_html( sprintf( 'زمان‌بندی: %s', notan_persian_digits( $item['schedule_text'] ) ) ); ?>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<div class="space-y-4 pt-4 border-t border-mist-200">
						<div>
							<div class="flex items-center justify-between text-xs sm:text-sm mb-2">
								<span class="font-semibold text-ink-900 tabular-nums" data-sessions-label>
									<?php
									echo esc_html(
										sprintf(
											'%s جلسه باقی‌مانده از %s جلسه',
											notan_persian_digits( $item['remaining_sessions'] ),
											notan_persian_digits( $item['total_sessions'] )
										)
									);
									?>
								</span>
								<span class="text-ink-700 tabular-nums" data-sessions-percent>
									<?php echo esc_html( sprintf( '%s٪ طی شده', notan_persian_digits( $item['progress_percent'] ) ) ); ?>
								</span>
							</div>
							<div class="w-full h-2 bg-mist-200 rounded-full overflow-hidden">
								<div class="h-full bg-brand-500 rounded-full transition-all" data-sessions-bar style="width: <?php echo esc_attr( $item['progress_percent'] ); ?>%;"></div>
							</div>
						</div>

						<div class="flex items-center justify-between gap-3">
							<button
								type="button"
								data-notan-checkin="<?php echo esc_attr( $item['id'] ); ?>"
								<?php echo $item['remaining_sessions'] <= 0 ? 'disabled' : ''; ?>
								class="h-10 px-4 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold transition-colors cursor-pointer"
							>
								<?php echo $item['remaining_sessions'] > 0 ? esc_html__( 'ثبت حضور جلسه امروز', 'notan' ) : esc_html__( 'جلسات تکمیل شد', 'notan' ); ?>
							</button>
							<span class="text-xs text-ink-600 tabular-nums">
								<?php echo esc_html( sprintf( 'شروع: %s', $item['assigned_at_jalali'] ) ); ?>
							</span>
						</div>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-10 text-center">
			<h3 class="text-base font-bold text-ink-900 mb-2"><?php esc_html_e( 'هنوز برنامه حضوری برای شما ثبت نشده است', 'notan' ); ?></h3>
			<p class="text-sm text-ink-600 mb-6">
				<?php esc_html_e( 'پس از ثبت‌نام در دوره‌های حضوری یا تخصیص برنامه توسط مربی، جلسات و حضور و غیاب شما در این بخش نمایش داده می‌شود.', 'notan' ); ?>
			</p>
			<a href="<?php echo esc_url( add_query_arg( 'format', 'in-person', $data['courses_archive_url'] ) ); ?>" class="notan-btn-primary">
				<?php esc_html_e( 'مشاهده دوره‌های حضوری باشگاه', 'notan' ); ?>
			</a>
		</div>
	<?php endif; ?>

<?php else : ?>
	<?php if ( $selected_assignment && ! empty( $hierarchy ) ) : ?>
		<div class="space-y-8">
			<!-- نوار سلسله‌مراتبی انتخاب رشته/برنامه ← ماه ← هفته ← جلسه روزانه -->
			<div class="bg-white border border-mist-200 rounded-xl p-5 sm:p-6 space-y-5">
				<div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
					<!-- گام ۱: انتخاب رشته ورزشی / برنامه -->
					<div class="lg:col-span-4">
						<div class="text-xs font-semibold text-ink-700 mb-2"><?php esc_html_e( '۱. انتخاب رشته و برنامه', 'notan' ); ?></div>
						<div class="flex flex-wrap gap-1.5 p-1 bg-mist-100 rounded-lg border border-mist-200">
							<?php foreach ( $online_assignments as $assign ) : ?>
								<?php
								$is_cur     = ( (int) $assign['id'] === (int) $selected_assignment['id'] );
								$assign_url = add_query_arg(
									array(
										'dash_tab'      => 'training',
										'mode'          => 'online',
										'assignment_id' => $assign['id'],
									),
									$base_url
								);
								?>
								<a
									href="<?php echo esc_url( $assign_url ); ?>"
									class="py-2 px-3 text-xs font-semibold rounded-md transition-colors <?php echo $is_cur ? 'bg-ink-900 text-mist-50' : 'text-ink-700 hover:text-ink-900'; ?>"
								>
									<?php echo esc_html( $assign['sport_name'] ); ?>
								</a>
							<?php endforeach; ?>
						</div>
					</div>

					<!-- گام ۲: انتخاب ماه -->
					<div class="lg:col-span-5">
						<div class="text-xs font-semibold text-ink-700 mb-2"><?php esc_html_e( '۲. انتخاب ماه برنامه', 'notan' ); ?></div>
						<div class="flex flex-wrap gap-1.5">
							<?php foreach ( $hierarchy as $m ) : ?>
								<?php
								$is_cur_m = ( $selected_month && (int) $m['id'] === (int) $selected_month['id'] );
								$m_url    = add_query_arg(
									array(
										'dash_tab'      => 'training',
										'mode'          => 'online',
										'assignment_id' => $selected_assignment['id'],
										'month_id'      => $m['id'],
									),
									$base_url
								);
								?>
								<a
									href="<?php echo esc_url( $m_url ); ?>"
									class="px-3.5 py-2 text-xs font-semibold rounded-lg border transition-colors <?php echo $is_cur_m ? 'bg-brand-500 text-white border-brand-500' : 'bg-mist-50 text-ink-800 border-mist-200 hover:bg-mist-100'; ?>"
								>
									<?php echo esc_html( notan_persian_digits( $m['title'] ) ); ?>
								</a>
							<?php endforeach; ?>
						</div>
					</div>

					<!-- گام ۳: انتخاب هفته -->
					<div class="lg:col-span-3">
						<div class="text-xs font-semibold text-ink-700 mb-2"><?php esc_html_e( '۳. انتخاب هفته', 'notan' ); ?></div>
						<div class="flex flex-wrap gap-1.5">
							<?php if ( $selected_month && ! empty( $selected_month['weeks'] ) ) : ?>
								<?php foreach ( $selected_month['weeks'] as $w ) : ?>
									<?php
									$is_cur_w = ( $selected_week && (int) $w['id'] === (int) $selected_week['id'] );
									$w_url    = add_query_arg(
										array(
											'dash_tab'      => 'training',
											'mode'          => 'online',
											'assignment_id' => $selected_assignment['id'],
											'month_id'      => $selected_month['id'],
											'week_id'       => $w['id'],
										),
										$base_url
									);
									?>
									<a
										href="<?php echo esc_url( $w_url ); ?>"
										class="px-3.5 py-2 text-xs font-semibold rounded-lg border transition-colors <?php echo $is_cur_w ? 'bg-ink-900 text-mist-50 border-ink-900' : 'bg-mist-50 text-ink-800 border-mist-200 hover:bg-mist-100'; ?>"
									>
										<?php echo esc_html( notan_persian_digits( $w['title'] ) ); ?>
									</a>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<!-- گام ۴: انتخاب جلسه تمرینی روزانه -->
				<?php if ( $selected_week ) : ?>
					<div class="pt-4 border-t border-mist-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
						<div class="flex flex-wrap items-center gap-2">
							<span class="text-xs font-semibold text-ink-700 ml-1"><?php esc_html_e( '۴. تمرین روزانه:', 'notan' ); ?></span>
							<?php if ( ! empty( $selected_week['sessions'] ) ) : ?>
								<?php foreach ( $selected_week['sessions'] as $sess ) : ?>
									<?php
									$is_cur_s = ( $selected_session && (int) $sess['id'] === (int) $selected_session['id'] );
									$s_url    = add_query_arg(
										array(
											'dash_tab'      => 'training',
											'mode'          => 'online',
											'assignment_id' => $selected_assignment['id'],
											'month_id'      => $selected_month['id'],
											'week_id'       => $selected_week['id'],
											'session_id'    => $sess['id'],
										),
										$base_url
									);
									$status_text = ( 'completed' === $sess['status'] )
										? __( 'تکمیل شده', 'notan' )
										: ( ( 'in_progress' === $sess['status'] ) ? __( 'در حال انجام', 'notan' ) : __( 'پیش‌رو', 'notan' ) );
									?>
									<a
										href="<?php echo esc_url( $s_url ); ?>"
										data-session-pill="<?php echo esc_attr( $sess['id'] ); ?>"
										class="px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors inline-flex items-center gap-2 <?php echo $is_cur_s ? 'bg-brand-500 text-white border-brand-500' : 'bg-white text-ink-800 border-mist-200 hover:bg-mist-100'; ?>"
									>
										<span class="notan-status-dot notan-status-dot--<?php echo esc_attr( $sess['status'] ); ?>" aria-hidden="true"></span>
										<span><?php echo esc_html( notan_persian_digits( $sess['day_label'] ) . ': ' . $sess['title'] ); ?></span>
										<span class="text-[11px] opacity-80">(<?php echo esc_html( $status_text ); ?>)</span>
									</a>
								<?php endforeach; ?>
							<?php else : ?>
								<span class="text-xs text-ink-600"><?php esc_html_e( 'جلسه‌ای برای این هفته تعریف نشده است.', 'notan' ); ?></span>
							<?php endif; ?>
						</div>

						<?php if ( ! empty( $selected_week['focus'] ) ) : ?>
							<div class="text-xs text-ink-700">
								<?php esc_html_e( 'تمرکز هفته:', 'notan' ); ?>
								<strong class="text-ink-900"><?php echo esc_html( $selected_week['focus'] ); ?></strong>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<!-- کارت جزئیات جلسه تمرینی روزانه -->
			<?php if ( $selected_session ) : ?>
				<div class="bg-white border border-mist-200 rounded-xl p-6 sm:p-8 space-y-8">
					<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-mist-200">
						<div>
							<div class="flex items-center flex-wrap gap-2 text-xs text-ink-700 mb-1.5">
								<span class="font-semibold text-brand-600"><?php echo esc_html( $selected_assignment['sport_name'] ); ?></span>
								<span aria-hidden="true">&middot;</span>
								<span><?php echo esc_html( $selected_session['training_type'] ); ?></span>
								<span aria-hidden="true">&middot;</span>
								<span><?php echo esc_html( sprintf( 'مربی: %s', $selected_assignment['coach_name'] ) ); ?></span>
								<span aria-hidden="true">&middot;</span>
								<span class="tabular-nums">
									<?php echo esc_html( sprintf( 'مدت تخمینی: %s دقیقه', notan_persian_digits( $selected_session['duration_minutes'] ) ) ); ?>
								</span>
							</div>
							<h3 class="text-xl font-extrabold text-ink-900">
								<?php echo esc_html( notan_persian_digits( $selected_session['day_label'] ) . ' — ' . $selected_session['title'] ); ?>
							</h3>
						</div>

						<button
							type="button"
							id="notan-session-complete-btn"
							data-assignment-id="<?php echo esc_attr( $selected_assignment['id'] ); ?>"
							data-session-id="<?php echo esc_attr( $selected_session['id'] ); ?>"
							data-completed="<?php echo $selected_session['is_completed'] ? '1' : '0'; ?>"
							class="h-10 px-4 rounded-lg text-xs sm:text-sm font-semibold inline-flex items-center gap-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer <?php echo $selected_session['is_completed'] ? 'bg-brand-50 text-brand-900 border border-brand-100 hover:bg-brand-100' : 'bg-brand-500 hover:bg-brand-600 text-white'; ?>"
						>
							<span>
								<?php echo $selected_session['is_completed'] ? esc_html__( 'تمرین تکمیل شده', 'notan' ) : esc_html__( 'ثبت تکمیل تمرین امروز', 'notan' ); ?>
							</span>
						</button>
					</div>

					<?php if ( ! empty( $selected_session['description'] ) ) : ?>
						<div>
							<h4 class="text-sm font-bold text-ink-900 mb-2"><?php esc_html_e( 'توضیحات جلسه', 'notan' ); ?></h4>
							<p class="text-sm text-ink-700 leading-relaxed"><?php echo wp_kses_post( nl2br( esc_html( $selected_session['description'] ) ) ); ?></p>
						</div>
					<?php endif; ?>

					<!-- جدول حرکات و دستورالعمل‌ها -->
					<div>
						<h4 class="text-sm font-bold text-ink-900 mb-3"><?php esc_html_e( 'جدول حرکات تمرینی', 'notan' ); ?></h4>
						<?php if ( ! empty( $selected_session['exercises'] ) ) : ?>
							<div class="overflow-x-auto border border-mist-200 rounded-lg">
								<table class="notan-dash-table w-full text-right text-xs sm:text-sm">
									<thead class="bg-mist-100 text-ink-700 border-b border-mist-200">
										<tr>
											<th><?php esc_html_e( 'حرکت / تمرین', 'notan' ); ?></th>
											<th><?php esc_html_e( 'ست', 'notan' ); ?></th>
											<th><?php esc_html_e( 'تکرار / مسافت', 'notan' ); ?></th>
											<th><?php esc_html_e( 'زمان استراحت', 'notan' ); ?></th>
											<th><?php esc_html_e( 'دستورالعمل و نکته فنی', 'notan' ); ?></th>
										</tr>
									</thead>
									<tbody class="divide-y divide-mist-200 bg-white">
										<?php foreach ( $selected_session['exercises'] as $ex ) : ?>
											<tr>
												<td class="font-semibold text-ink-900"><?php echo esc_html( isset( $ex['name'] ) ? $ex['name'] : '' ); ?></td>
												<td class="tabular-nums whitespace-nowrap"><?php echo esc_html( notan_persian_digits( isset( $ex['sets'] ) ? $ex['sets'] : '—' ) ); ?></td>
												<td class="tabular-nums whitespace-nowrap"><?php echo esc_html( notan_persian_digits( isset( $ex['reps'] ) ? $ex['reps'] : '—' ) ); ?></td>
												<td class="tabular-nums whitespace-nowrap"><?php echo esc_html( notan_persian_digits( isset( $ex['rest'] ) ? $ex['rest'] : '—' ) ); ?></td>
												<td class="text-ink-700"><?php echo esc_html( isset( $ex['instructions'] ) ? $ex['instructions'] : '' ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php else : ?>
							<p class="text-sm text-ink-600"><?php esc_html_e( 'برای این جلسه هنوز حرکتی ثبت نشده است.', 'notan' ); ?></p>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $selected_session['notes'] ) ) : ?>
						<div class="p-4 rounded-xl bg-brand-50 border border-brand-100">
							<div class="text-xs font-bold text-brand-900 mb-1"><?php esc_html_e( 'یادداشت و نکات مربی', 'notan' ); ?></div>
							<p class="text-xs sm:text-sm text-ink-800 leading-relaxed"><?php echo wp_kses_post( nl2br( esc_html( $selected_session['notes'] ) ) ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $selected_session['video_url'] ) || ! empty( $selected_session['image_url'] ) || ! empty( $selected_session['audio_url'] ) ) : ?>
						<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-2">
							<?php if ( ! empty( $selected_session['video_url'] ) ) : ?>
								<div class="border border-mist-200 rounded-xl p-4 bg-mist-50">
									<div class="text-xs font-bold text-ink-900 mb-2"><?php esc_html_e( 'ویدئوی آموزش تکنیک', 'notan' ); ?></div>
									<video controls class="w-full rounded-lg bg-ink-900" preload="metadata">
										<source src="<?php echo esc_url( $selected_session['video_url'] ); ?>" />
									</video>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $selected_session['image_url'] ) ) : ?>
								<div class="border border-mist-200 rounded-xl p-4 bg-mist-50">
									<div class="text-xs font-bold text-ink-900 mb-2"><?php esc_html_e( 'تصویر راهنمای فرم اجرا', 'notan' ); ?></div>
									<img src="<?php echo esc_url( $selected_session['image_url'] ); ?>" alt="<?php echo esc_attr( $selected_session['title'] ); ?>" class="w-full rounded-lg object-cover" />
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $selected_session['audio_url'] ) ) : ?>
								<div class="border border-mist-200 rounded-xl p-4 bg-mist-50">
									<div class="text-xs font-bold text-ink-900 mb-2"><?php esc_html_e( 'فایل صوتی مربی', 'notan' ); ?></div>
									<audio controls class="w-full">
										<source src="<?php echo esc_url( $selected_session['audio_url'] ); ?>" />
									</audio>
								</div>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- فرم گزارش هفتگی ورزشکار متصل به دیتابیس -->
			<?php if ( $selected_week ) : ?>
				<div class="bg-white border border-mist-200 rounded-xl p-6 sm:p-8">
					<div class="pb-5 mb-6 border-b border-mist-200">
						<p class="text-xs font-semibold text-brand-600 mb-1"><?php esc_html_e( 'ارزیابی پایان هفته برای مربی', 'notan' ); ?></p>
						<h3 class="text-lg sm:text-xl font-extrabold text-ink-900">
							<?php echo esc_html( sprintf( 'فرم گزارش هفتگی — %s', notan_persian_digits( $selected_week['title'] ) ) ); ?>
						</h3>
						<p class="text-xs sm:text-sm text-ink-600 mt-1">
							<?php esc_html_e( 'وضعیت انرژی، درصد انجام تمرینات و یادداشت خود را برای بررسی مربی ثبت کنید.', 'notan' ); ?>
						</p>
					</div>

					<form id="notan-weekly-report-form" class="space-y-6" enctype="multipart/form-data">
						<input type="hidden" name="assignment_id" value="<?php echo esc_attr( $selected_assignment['id'] ); ?>" />
						<input type="hidden" name="week_id" value="<?php echo esc_attr( $selected_week['id'] ); ?>" />
						<input type="hidden" name="feeling" id="notan-feeling-input" value="عالی و پرانرژی" />

						<div>
							<label class="block text-xs sm:text-sm font-bold text-ink-900 mb-2.5">
								<?php esc_html_e( 'احساس و سطح انرژی شما در این هفته چگونه بود؟', 'notan' ); ?>
							</label>
							<div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5" id="notan-feeling-group">
								<?php
								$feelings = array( 'عالی و پرانرژی', 'خوب و متعادل', 'خسته اما انجام شد', 'نیاز به ریکاوری' );
								foreach ( $feelings as $idx => $feeling_label ) :
									?>
									<button
										type="button"
										data-feeling-btn="<?php echo esc_attr( $feeling_label ); ?>"
										class="py-3 px-3 rounded-lg border text-xs sm:text-sm font-semibold transition-colors cursor-pointer <?php echo 0 === $idx ? 'bg-ink-900 text-mist-50 border-ink-900' : 'bg-mist-50 text-ink-800 border-mist-200 hover:bg-mist-100'; ?>"
									>
										<?php echo esc_html( $feeling_label ); ?>
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<div>
							<div class="flex items-center justify-between mb-2">
								<label for="notan-report-completion" class="text-xs sm:text-sm font-bold text-ink-900">
									<?php esc_html_e( 'میزان تکمیل تمرین‌های این هفته', 'notan' ); ?>
								</label>
								<span id="notan-report-completion-val" class="text-base font-extrabold text-brand-600 tabular-nums">۱۰۰٪</span>
							</div>
							<input
								type="range"
								id="notan-report-completion"
								name="completion_percent"
								min="0"
								max="100"
								step="5"
								value="100"
								class="w-full notan-range"
							/>
						</div>

						<div>
							<label for="notan-report-notes" class="block text-xs sm:text-sm font-bold text-ink-900 mb-2">
								<?php esc_html_e( 'یادداشت برای مربی (رکورد وزنه‌ها، زمان دویدن یا نکات بدنی)', 'notan' ); ?>
							</label>
							<textarea
								id="notan-report-notes"
								name="notes"
								rows="3"
								placeholder="<?php esc_attr_e( 'گزارش تمرین این هفته خود را بنویسید...', 'notan' ); ?>"
								class="w-full p-3.5 rounded-lg border border-slate-300 bg-mist-50 text-sm text-ink-900"
							></textarea>
						</div>

						<div>
							<label for="notan-report-file" class="block text-xs sm:text-sm font-bold text-ink-900 mb-2">
								<?php esc_html_e( 'پیوست تصویر، PDF یا ویدئوی کوتاه (حداکثر ۱۰ مگابایت)', 'notan' ); ?>
							</label>
							<input type="file" id="notan-report-file" name="report_file" accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov" class="text-xs text-ink-700" />
						</div>

						<div id="notan-report-feedback" class="hidden"></div>

						<div>
							<button type="submit" class="notan-btn-primary">
								<?php esc_html_e( 'ثبت گزارش هفتگی در پرونده', 'notan' ); ?>
							</button>
						</div>
					</form>

					<div id="notan-reports-archive" class="mt-8 pt-6 border-t border-mist-200 <?php echo empty( $weekly_reports ) ? 'hidden' : ''; ?>">
						<h4 class="text-sm font-bold text-ink-900 mb-4"><?php esc_html_e( 'تاریخچه گزارش‌های ثبت‌شده', 'notan' ); ?></h4>
						<div id="notan-reports-list" class="space-y-3">
							<?php foreach ( $weekly_reports as $rep ) : ?>
								<div class="p-4 rounded-lg bg-mist-50 border border-mist-200 text-xs sm:text-sm">
									<div class="flex flex-wrap items-center justify-between gap-2 mb-2">
										<span class="font-bold text-ink-900"><?php echo esc_html( notan_persian_digits( $rep['context_label'] ) ); ?></span>
										<span class="text-xs text-ink-600 tabular-nums">
											<?php
											echo esc_html(
												sprintf(
													'%s · تکمیل %s٪ · %s',
													$rep['date_jalali'],
													notan_persian_digits( $rep['completion_percent'] ),
													$rep['feeling']
												)
											);
											?>
										</span>
									</div>
									<?php if ( ! empty( $rep['notes'] ) ) : ?>
										<p class="text-ink-700 leading-relaxed"><?php echo esc_html( $rep['notes'] ); ?></p>
									<?php endif; ?>
									<?php if ( ! empty( $rep['attachment_url'] ) ) : ?>
										<div class="mt-2">
											<a href="<?php echo esc_url( $rep['attachment_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand-600 hover:text-brand-700">
												<?php echo esc_html( sprintf( 'مشاهده فایل پیوست: %s', $rep['attachment_name'] ) ); ?>
											</a>
										</div>
									<?php endif; ?>
									<?php if ( ! empty( $rep['coach_reply'] ) ) : ?>
										<div class="mt-3 p-3 rounded-lg bg-brand-50 border border-brand-100 text-xs text-brand-900">
											<strong><?php esc_html_e( 'پاسخ مربی:', 'notan' ); ?></strong>
											<?php echo esc_html( $rep['coach_reply'] ); ?>
										</div>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-10 text-center">
			<h3 class="text-base font-bold text-ink-900 mb-2"><?php esc_html_e( 'هنوز برنامه تمرینی اختصاصی برای شما تنظیم نشده است', 'notan' ); ?></h3>
			<p class="text-sm text-ink-600 mb-6">
				<?php esc_html_e( 'پس از تخصیص برنامه ماهانه توسط مربیان نوتان، جلسات روزانه و جدول حرکات شما اینجا نمایش داده می‌شود. همچنین می‌توانید دوره‌های آموزشی بومی آکادمی را مشاهده کنید.', 'notan' ); ?>
			</p>
			<div class="flex flex-wrap items-center justify-center gap-3">
				<a href="<?php echo esc_url( $data['courses_archive_url'] ); ?>" class="notan-btn-primary">
					<?php esc_html_e( 'مشاهده دوره‌های آموزشی آکادمی', 'notan' ); ?>
				</a>
				<a href="<?php echo esc_url( $data['courses_archive_url'] ); ?>" class="h-11 px-5 rounded-lg border border-slate-300 bg-mist-50 hover:bg-mist-100 text-ink-800 text-sm font-semibold inline-flex items-center">
					<?php esc_html_e( 'مرور همه دوره‌های آکادمی', 'notan' ); ?>
				</a>
			</div>
		</div>
	<?php endif; ?>
<?php endif; ?>
