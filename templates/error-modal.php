<div class="ecomdrive-error-modal">
    <div class="ecomdrive-error-content">
        <div class="ecomdrive-error-icon-wrapper">
            <svg class="ecomdrive-error-icon-svg" width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="12" cy="12" r="10" stroke="#EF4444" stroke-width="2"/>
                <path d="M12 8V12" stroke="#EF4444" stroke-width="2" stroke-linecap="round"/>
                <path d="M12 16H12.01" stroke="#EF4444" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>

        <div class="ecomdrive-error-title">
            <?php 
            $error_title = get_option('ecomdrive_error_title');
            echo esc_html($error_title && trim($error_title) ? $error_title : 'Order Cannot Be Placed'); 
            ?>
        </div>
        
        <div class="ecomdrive-error-message"></div>
        
        <div class="ecomdrive-contact-info">
            <h4>
                <?php 
                $help_text = get_option('ecomdrive_help_text');
                echo esc_html($help_text && trim($help_text) ? $help_text : 'Need Help?'); 
                ?>
            </h4>
            <div class="ecomdrive-contact-items">
                <?php if (get_option('ecomdrive_mobile_number')): ?>
                <a href="tel:<?php echo esc_attr(get_option('ecomdrive_mobile_number')); ?>" class="ecomdrive-contact-item">
                    <div class="ecomdrive-icon-box">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M18.3333 14.1V16.6C18.3333 17.4 17.6667 18.0667 16.8583 18.0833C16.575 18.0833 16.2917 18.0833 16 18.0833C8.64167 18.0833 2.66667 12.1083 2.66667 4.75C2.66667 4.46667 2.66667 4.18333 2.68333 3.9C2.7 3.09167 3.36667 2.425 4.175 2.425H6.675C7.075 2.425 7.41667 2.70833 7.48333 3.1C7.54167 3.475 7.6 3.84167 7.68333 4.2C7.76667 4.575 7.65 4.96667 7.375 5.24167L5.99167 6.625C7.06667 8.71667 8.775 10.4167 10.8583 11.5L12.2417 10.1167C12.5167 9.84167 12.9083 9.72917 13.2833 9.80833C13.6417 9.89167 14.0083 9.95 14.3833 10.0083C14.775 10.075 15.0583 10.4167 15.0583 10.8167V13.3167C15.0667 13.3083 15.0667 13.3 15.0667 13.2917" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <span><?php echo esc_html(get_option('ecomdrive_mobile_number')); ?></span>
                </a>
                <?php endif; ?>

                <?php if (get_option('ecomdrive_whatsapp_number')): ?>
                <a href="https://wa.me/<?php echo esc_attr(str_replace(['+', '-', ' '], '', get_option('ecomdrive_whatsapp_number'))); ?>" 
                   target="_blank" 
                   class="ecomdrive-contact-item">
                    <div class="ecomdrive-icon-box">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M17.05 2.91C16.1332 1.98392 15.0412 1.24967 13.8376 0.750111C12.6341 0.250557 11.3431 -0.00448105 10.04 2.10005e-05C4.58 2.10005e-05 0.13 4.45002 0.13 9.91002C0.13 11.66 0.59 13.36 1.45 14.86L0.05 20L5.3 18.62C6.75 19.41 8.38 19.83 10.04 19.83C15.5 19.83 19.95 15.38 19.95 9.92002C19.95 7.27002 18.92 4.78002 17.05 2.91002V2.91ZM10.04 18.15C8.56 18.15 7.11 17.75 5.84 17L5.54 16.82L2.42 17.64L3.25 14.6L3.05 14.29C2.2278 12.977 1.79113 11.4592 1.79 9.91002C1.79 5.37002 5.49 1.67002 10.03 1.67002C12.23 1.67002 14.3 2.53002 15.85 4.09002C16.6175 4.85396 17.2257 5.76266 17.6394 6.76342C18.0531 7.76419 18.264 8.83711 18.26 9.92002C18.28 14.46 14.58 18.15 10.04 18.15ZM14.56 11.99C14.31 11.87 13.09 11.27 12.87 11.18C12.64 11.1 12.48 11.06 12.31 11.3C12.14 11.55 11.67 12.11 11.53 12.27C11.39 12.44 11.24 12.46 10.99 12.33C10.74 12.21 9.94 11.94 8.99 11.1C8.26 10.44 7.77 9.63002 7.62 9.38002C7.48 9.13002 7.6 9.00002 7.73 8.87002C7.84 8.76002 7.98 8.58002 8.1 8.44002C8.22 8.30002 8.27 8.19002 8.35 8.03002C8.43 7.86002 8.39 7.72002 8.33 7.60002C8.27 7.48002 7.77 6.26002 7.57 5.76002C7.37 5.28002 7.16 5.34002 7.01 5.33002H6.53C6.36 5.33002 6.1 5.39002 5.87 5.64002C5.65 5.89002 5.01 6.49002 5.01 7.71002C5.01 8.93002 5.9 10.11 6.02 10.27C6.14 10.44 7.77 12.94 10.25 14.01C10.84 14.27 11.3 14.42 11.66 14.53C12.25 14.72 12.79 14.69 13.22 14.63C13.7 14.56 14.69 14.03 14.89 13.45C15.1 12.87 15.1 12.38 15.03 12.27C14.96 12.16 14.81 12.11 14.56 11.99Z" fill="currentColor"/>
                        </svg>
                    </div>
                    <span><?php echo esc_html(get_option('ecomdrive_whatsapp_number')); ?></span>
                </a>
                <?php endif; ?>

                <?php if (get_option('ecomdrive_messageurl')): ?>
                <a href="<?php echo esc_url(get_option('ecomdrive_messageurl')); ?>" 
                   target="_blank" 
                   class="ecomdrive-contact-item">
                    <div class="ecomdrive-icon-box">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M10 0C4.478 0 0 4.149 0 9.27C0 11.778 1.117 14.034 2.906 15.594C2.967 16.139 2.908 17.544 1.648 18.803C1.433 19.018 1.359 19.339 1.458 19.633C1.556 19.927 1.811 20.127 2.117 20.155C2.182 20.161 3.109 20.227 4.36 19.973C5.195 19.805 5.975 19.509 6.665 19.109C7.782 19.427 8.915 19.54 10 19.54C15.522 19.54 20 15.391 20 10.27C20 5.149 15.522 0 10 0ZM5.5 11.5C4.672 11.5 4 10.828 4 10C4 9.172 4.672 8.5 5.5 8.5C6.328 8.5 7 9.172 7 10C7 10.828 6.328 11.5 5.5 11.5ZM10 11.5C9.172 11.5 8.5 10.828 8.5 10C8.5 9.172 9.172 8.5 10 8.5C10.828 8.5 11.5 9.172 11.5 10C11.5 10.828 10.828 11.5 10 11.5ZM14.5 11.5C13.672 11.5 13 10.828 13 10C13 9.172 13.672 8.5 14.5 8.5C15.328 8.5 16 9.172 16 10C16 10.828 15.328 11.5 14.5 11.5Z" fill="currentColor"/>
                        </svg>
                    </div>
                    <span>Message Us</span>
                </a>
                <?php endif; ?>
            </div>
        </div>

        <button class="ecomdrive-error-button">Close</button>
    </div>
</div>
