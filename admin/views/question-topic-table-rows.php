<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php if ( empty( $topics ) ) : ?>
                        <tr><td colspan="3"><?php esc_html_e( 'No topics found for Questions.', 'quizbank-pro' ); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ( $topics as $topic ) : 
                            // Prepare security nonces for safe deletions
                            $delete_nonce = wp_create_nonce( 'qbp_delete_topic_' . $topic->id );
                            $edit_url   = admin_url( 'admin.php?page=qbp-question-topics&action=edit&topic_id=' . $topic->id );
                            $delete_url = admin_url( 'admin.php?page=qbp-question-topics&action=delete&topic_id=' . $topic->id . '&_wpnonce=' . $delete_nonce );
                            ?>
                            <tr class="qbp-row-hover">
                                <td><strong><?php echo esc_html( $topic->id ); ?></strong></td>
                                <td>
                                    <div style="font-weight: 600; color: #23282d; font-size:14px;"><?php echo esc_html( $topic->question_topic_name ); ?></div>
                                    <!-- Native row-actions menu wrapper handles visibility cleanly on hover -->
                                    <div class="row-actions" style="font-size:12px; padding:2px 0 0 0;">
                                        <span class="edit">
                                            <a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'quizbank-pro' ); ?></a> | 
                                        </span>
                                        <span class="trash">
                                            <a href="<?php echo esc_url( $delete_url ); ?>" style="color:#b32d2e;" onclick="return confirm('<?php esc_html_e( 'Are you absolutely sure you want to delete this topic?', 'quizbank-pro' ); ?>');">
                                                <?php esc_html_e( 'Delete', 'quizbank-pro' ); ?>
                                            </a>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <?php 
                                    try {
                                        $utc_time = new DateTimeImmutable( $topic->created_at, new DateTimeZone( 'UTC' ) );
                                        $est_time = $utc_time->setTimezone( new DateTimeZone( 'America/New_York' ) );
                                        echo esc_html( $est_time->format( 'F j, Y g:i a' ) );
                                    } catch ( Exception $e ) {
                                        echo esc_html( $topic->created_at );
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
