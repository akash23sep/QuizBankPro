<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php if ( empty( $quiz_topics ) ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'No quiz topics found.', 'quizbank-pro' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $quiz_topics as $quiz_topic ) :
							$delete_nonce = wp_create_nonce( 'qbp_delete_quiz_topic_' . $quiz_topic->id );
							$edit_url     = admin_url( 'admin.php?page=qbp-quiz-topics&action=edit&quiz_topic_id=' . $quiz_topic->id );
							$delete_url   = admin_url( 'admin.php?page=qbp-quiz-topics&action=delete&quiz_topic_id=' . $quiz_topic->id . '&_wpnonce=' . $delete_nonce );
							?>
							<tr class="qbp-row-hover">
								<td><strong><?php echo esc_html( $quiz_topic->id ); ?></strong></td>
								<td>
									<div style="font-weight: 600; color: #23282d; font-size:14px;"><?php echo esc_html( $quiz_topic->quiz_topic_name ); ?></div>
									<div class="row-actions" style="font-size:12px; padding:2px 0 0 0;">
										<span class="edit">
											<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'quizbank-pro' ); ?></a> |
										</span>
										<span class="trash">
											<a href="<?php echo esc_url( $delete_url ); ?>" style="color:#b32d2e;" onclick="return confirm('<?php echo esc_js( __( 'Are you absolutely sure you want to delete this quiz topic?', 'quizbank-pro' ) ); ?>');">
												<?php esc_html_e( 'Delete', 'quizbank-pro' ); ?>
											</a>
										</span>
									</div>
								</td>
								<td>
									<?php
									try {
										$utc_time = new DateTimeImmutable( $quiz_topic->created_at, new DateTimeZone( 'UTC' ) );
										$est_time = $utc_time->setTimezone( new DateTimeZone( 'America/New_York' ) );
										echo esc_html( $est_time->format( 'F j, Y g:i a' ) );
									} catch ( Exception $e ) {
										echo esc_html( $quiz_topic->created_at );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
