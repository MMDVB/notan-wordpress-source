<?php
/**
 * Notan Dashboard Partial — Tutor LMS Enrolled Courses & Quizzes Tab
 *
 * نمایش دوره‌های ثبت‌نام‌شده واقعی از موتور Tutor LMS:
 * - تصویر، عنوان، مدرس، وضعیت ثبت‌نام، درصد پیشرفت واقعی و تعداد درس‌های تکمیل‌شده
 * - دکمه «ادامه یادگیری» متصل به درس بعدی در Tutor LMS
 * - لیست سرفصل‌ها، درس‌ها و وضعیت آزمون‌های واقعی کاربر
 * - مرور دسته‌بندی‌های دوره‌های آکادمی
 *
 * @package Notan
 * @var array $data داده‌های کنترلر داشبورد.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$lms_courses = $data['lms_courses'];
$categories  = $data['course_categories'];
?>

<?php if ( ! $data['tutor_active'] ) : ?>
	<div class="bg-white border border-mist-200 rounded-xl p-8 text-center">
		<h3 class="text-base font-bold text-ink-900 mb-2"><?php esc_html_e( 'ماژول دوره‌های بومی آکادمی نوتان', 'notan' ); ?></h3>
		<p class="text-sm text-ink-600">
			<?php esc_html_e( 'برای مشاهده دوره‌های آموزشی بومی، سرفصل‌ها و پیگیری پیشرفت، افزونه مدیریت آکادمی نوتان (Notan Academy) را در پیشخوان وردپرس فعال نمایید.', 'notan' ); ?>
		</p>
	</div>
	<?php return; ?>
<?php endif; ?>

<div class="space-y-8">
	<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
		<div>
			<h2 class="text-xl font-extrabold text-ink-900"><?php esc_html_e( 'دوره‌های آموزشی من (Tutor LMS)', 'notan' ); ?></h2>
			<p class="text-xs sm:text-sm text-ink-600 mt-0.5">
				<?php esc_html_e( 'فهرست دوره‌هایی که در آن‌ها ثبت‌نام کرده‌اید همراه با پیشرفت واقعی و آزمون‌ها', 'notan' ); ?>
			</p>
		</div>
		<a href="<?php echo esc_url( $data['courses_archive_url'] ); ?>" class="text-sm font-semibold text-brand-600 hover:text-brand-700">
			<?php esc_html_e( 'مشاهده همه دوره‌های آکادمی', 'notan' ); ?> &larr;
		</a>
	</div>

	<?php if ( ! empty( $lms_courses ) ) : ?>
		<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
			<?php foreach ( $lms_courses as $course ) : ?>
				<article class="bg-white border border-mist-200 rounded-xl overflow-hidden flex flex-col">
					<div class="grid grid-cols-1 sm:grid-cols-12">
						<a href="<?php echo esc_url( $course['permalink'] ); ?>" class="sm:col-span-4 bg-ink-800 block min-h-[160px] overflow-hidden">
							<?php if ( ! empty( $course['thumbnail_url'] ) ) : ?>
								<img
									src="<?php echo esc_url( $course['thumbnail_url'] ); ?>"
									alt="<?php echo esc_attr( $course['title'] ); ?>"
									class="w-full h-full object-cover"
								/>
							<?php else : ?>
								<div class="w-full h-full flex items-center justify-center bg-gradient-to-br from-ink-800 to-ink-900 text-brand-300 font-display font-bold p-4 text-center">
									NOTAN LMS
								</div>
							<?php endif; ?>
						</a>

						<div class="sm:col-span-8 p-5 flex flex-col justify-between gap-4">
							<div>
								<div class="flex items-center justify-between gap-2 text-xs mb-2">
									<span class="px-2.5 py-1 rounded-md font-semibold <?php echo $course['is_completed'] ? 'bg-brand-50 text-brand-700 border border-brand-100' : 'bg-mist-100 text-ink-800'; ?>">
										<?php echo esc_html( $course['enrollment_status'] ); ?>
									</span>
									<span class="text-ink-600">
										<?php echo esc_html( sprintf( 'مدرس: %s', $course['instructor'] ) ); ?>
									</span>
								</div>

								<h3 class="text-base font-bold text-ink-900 leading-snug mb-3">
									<a href="<?php echo esc_url( $course['permalink'] ); ?>" class="hover:text-brand-600 transition-colors">
										<?php echo esc_html( $course['title'] ); ?>
									</a>
								</h3>

								<div class="mb-3">
									<div class="flex items-center justify-between text-xs mb-1.5">
										<span class="text-ink-700 tabular-nums">
											<?php
											echo esc_html(
												sprintf(
													'%s از %s درس تکمیل شده',
													notan_persian_digits( $course['completed_lessons'] ),
													notan_persian_digits( $course['total_lessons'] )
												)
											);
											?>
										</span>
										<span class="font-bold text-brand-600 tabular-nums">
											<?php echo esc_html( sprintf( '%s٪', notan_persian_digits( $course['progress_percent'] ) ) ); ?>
										</span>
									</div>
									<div class="w-full h-2 bg-mist-200 rounded-full overflow-hidden">
										<div class="h-full bg-brand-500 rounded-full" style="width: <?php echo esc_attr( $course['progress_percent'] ); ?>%;"></div>
									</div>
								</div>
							</div>

							<div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-mist-200">
								<a href="<?php echo esc_url( $course['continue_url'] ); ?>" class="h-9 px-4 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold inline-flex items-center">
									<?php echo $course['is_completed'] ? esc_html__( 'مرور دوره', 'notan' ) : esc_html__( 'ادامه یادگیری', 'notan' ); ?>
								</a>
								<a href="<?php echo esc_url( $course['permalink'] ); ?>" class="text-xs font-semibold text-ink-700 hover:text-ink-900">
									<?php esc_html_e( 'صفحه معرفی دوره', 'notan' ); ?>
								</a>
							</div>
						</div>
					</div>

					<?php if ( ! empty( $course['topics'] ) || ! empty( $course['quizzes'] ) ) : ?>
						<details class="border-t border-mist-200 bg-mist-50 px-5 py-3">
							<summary class="text-xs font-bold text-ink-800 cursor-pointer">
								<?php esc_html_e( 'مشاهده لیست درس‌ها و وضعیت آزمون‌ها', 'notan' ); ?>
							</summary>
							<div class="mt-4 space-y-4">
								<?php foreach ( $course['topics'] as $topic ) : ?>
									<div>
										<div class="text-xs font-bold text-ink-900 mb-2"><?php echo esc_html( $topic['title'] ); ?></div>
										<?php if ( ! empty( $topic['items'] ) ) : ?>
											<ul class="space-y-1.5" style="list-style:none; margin:0; padding:0;">
												<?php foreach ( $topic['items'] as $lesson_item ) : ?>
													<li class="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-white border border-mist-200 text-xs">
														<a href="<?php echo esc_url( $lesson_item['permalink'] ); ?>" class="text-ink-800 hover:text-brand-600 font-medium">
															<?php echo esc_html( $lesson_item['title'] ); ?>
														</a>
														<span class="<?php echo $lesson_item['is_completed'] ? 'text-brand-600 font-bold' : 'text-ink-600'; ?>">
															<?php
															if ( 'tutor_quiz' === $lesson_item['post_type'] ) {
																esc_html_e( 'آزمون', 'notan' );
															} elseif ( $lesson_item['is_completed'] ) {
																esc_html_e( 'تکمیل شده', 'notan' );
															} else {
																esc_html_e( 'مشاهده درس', 'notan' );
															}
															?>
														</span>
													</li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>

								<?php if ( ! empty( $course['quizzes'] ) ) : ?>
									<div class="pt-3 border-t border-mist-200">
										<div class="text-xs font-bold text-ink-900 mb-2"><?php esc_html_e( 'نتایج آزمون‌های دوره', 'notan' ); ?></div>
										<div class="space-y-1.5">
											<?php foreach ( $course['quizzes'] as $quiz ) : ?>
												<div class="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-white border border-mist-200 text-xs">
													<a href="<?php echo esc_url( $quiz['permalink'] ); ?>" class="font-semibold text-ink-900 hover:text-brand-600">
														<?php echo esc_html( $quiz['title'] ); ?>
													</a>
													<span class="tabular-nums <?php echo $quiz['is_completed'] ? 'text-brand-700 font-bold' : 'text-ink-600'; ?>">
														<?php echo esc_html( $quiz['status_label'] . ( '—' !== $quiz['score_label'] ? ' (' . $quiz['score_label'] . ')' : '' ) ); ?>
													</span>
												</div>
											<?php endforeach; ?>
										</div>
									</div>
								<?php endif; ?>
							</div>
						</details>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-10 text-center">
			<h3 class="text-base font-bold text-ink-900 mb-2"><?php esc_html_e( 'هنوز در هیچ دوره Tutor LMS ثبت‌نام نکرده‌اید', 'notan' ); ?></h3>
			<p class="text-sm text-ink-600 mb-6">
				<?php esc_html_e( 'پس از ثبت‌نام در دوره‌های آکادمی، درس‌ها، پیشرفت و آزمون‌های شما به صورت زنده در این بخش نمایش داده می‌شوند.', 'notan' ); ?>
			</p>
			<a href="<?php echo esc_url( $data['courses_archive_url'] ); ?>" class="notan-btn-primary">
				<?php esc_html_e( 'انتخاب و ثبت‌نام در دوره', 'notan' ); ?>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $categories ) ) : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-6">
			<h3 class="text-sm font-bold text-ink-900 mb-4"><?php esc_html_e( 'دسته‌بندی رشته‌های آموزشی آکادمی', 'notan' ); ?></h3>
			<div class="flex flex-wrap gap-3">
				<?php foreach ( $categories as $cat ) : ?>
					<a href="<?php echo esc_url( $cat['url'] ); ?>" class="px-4 py-2.5 rounded-lg bg-mist-50 hover:bg-brand-50 border border-mist-200 hover:border-brand-300 text-xs font-semibold text-ink-800 transition-colors inline-flex items-center gap-2">
						<span><?php echo esc_html( $cat['name'] ); ?></span>
						<span class="text-brand-600 tabular-nums">(<?php echo esc_html( notan_persian_digits( $cat['count'] ) ); ?>)</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
