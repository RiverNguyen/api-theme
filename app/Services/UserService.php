<?php

namespace App\Services;

/**
 * User service for authentication operations
 */
class UserService
{
    /**
     * Find user by email
     */
    public function findByEmail($email)
    {
        return \get_user_by('email', \sanitize_email($email));
    }

    /**
     * Find user by username
     */
    public function findByUsername($username)
    {
        return \get_user_by('login', \sanitize_user($username));
    }

    /**
     * Find user by ID
     */
    public function findById($userId)
    {
        return \get_user_by('ID', intval($userId));
    }

    /**
     * Check if email exists
     */
    public function emailExists($email)
    {
        return \email_exists(\sanitize_email($email));
    }

    /**
     * Check if username exists
     */
    public function usernameExists($username)
    {
        return \username_exists(\sanitize_user($username));
    }

    /**
     * Create new user
     */
    public function create($userData)
    {
        $userData = array_map('sanitize_text_field', $userData);

        $userData['role'] = isset($userData['role']) ? $userData['role'] : 'subscriber';

        $userId = \wp_create_user(
            $userData['username'],
            $userData['password'],
            $userData['email']
        );

        if (\is_wp_error($userId)) {
            return $userId;
        }

        // Update additional user data
        if (isset($userData['first_name'])) {
            \wp_update_user([
                'ID' => $userId,
                'first_name' => $userData['first_name'],
                'display_name' => $userData['first_name']
            ]);
        }

        return \get_user_by('ID', $userId);
    }

    /**
     * Get public user info (safe to expose)
     */
    public function getPublicInfo($user)
    {
        if (!$user || !($user instanceof \WP_User)) {
            return null;
        }

        $userInfo = [
            'id' => $user->ID,
            'username' => $user->user_login,
            'email' => $user->user_email,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'display_name' => $user->display_name,
            'registered' => $user->user_registered,
            'roles' => $user->roles,
            'capabilities' => array_keys($user->allcaps),
        ];

        // Add custom meta fields
        $customFields = [
            'phone' => \get_user_meta($user->ID, 'phone', true),
            'gender' => \get_user_meta($user->ID, 'gender', true),
            'date_of_birth' => \get_user_meta($user->ID, 'date_of_birth', true),
            'email_verified' => (bool) \get_user_meta($user->ID, 'email_verified', true),
            'is_google_user' => (bool) \get_user_meta($user->ID, 'is_google_user', true),
            'google_picture' => \get_user_meta($user->ID, 'google_picture', true),
            'avatar_url' => \get_user_meta($user->ID, 'avatar_url', true),
            'city' => \get_user_meta($user->ID, 'city', true),
            'district' => \get_user_meta($user->ID, 'district', true),
            'address' => \get_user_meta($user->ID, 'address', true),
        ];

        $userInfo = array_merge($userInfo, array_filter($customFields, function ($value) {
            return $value !== '' && $value !== null;
        }));

        return $userInfo;
    }

    /**
     * Update user profile
     */
    public function updateProfile($userId, $data)
    {
        $user = $this->findById($userId);
        if (!$user) {
            return new \WP_Error('user_not_found', 'User not found');
        }

        $updateData = ['ID' => $userId];

        // Update basic fields
        if (isset($data['first_name'])) {
            $updateData['first_name'] = \sanitize_text_field($data['first_name']);
            $updateData['display_name'] = \sanitize_text_field($data['first_name']);
        }

        if (isset($data['last_name'])) {
            $updateData['last_name'] = \sanitize_text_field($data['last_name']);
        }

        $result = \wp_update_user($updateData);
        if (\is_wp_error($result)) {
            return $result;
        }

        // Update custom meta fields
        $this->updateUserMeta($userId, $data);

        return $this->getPublicInfo($this->findById($userId));
    }

    /**
     * Update user meta fields
     */
    private function updateUserMeta($userId, $data)
    {
        // Update phone number
        if (isset($data['phone'])) {
            \update_user_meta($userId, 'phone', \sanitize_text_field($data['phone']));
        }

        // Update gender
        if (isset($data['gender'])) {
            $gender = \sanitize_text_field($data['gender']);
            if (in_array($gender, ['male', 'female', 'other'])) {
                \update_user_meta($userId, 'gender', $gender);
            }
        }

        // Update date of birth
        if (isset($data['date_of_birth'])) {
            $dateOfBirth = \sanitize_text_field($data['date_of_birth']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOfBirth)) {
                \update_user_meta($userId, 'date_of_birth', $dateOfBirth);
            }
        }
        // Update city
        if (isset($data['city'])) {
            \update_user_meta($userId, 'city', \sanitize_text_field($data['city']));
        }
        // Update district
        if (isset($data['district'])) {
            \update_user_meta($userId, 'district', \sanitize_text_field($data['district']));
        }
        // Update address
        if (isset($data['address'])) {
            \update_user_meta($userId, 'address', \sanitize_text_field($data['address']));
        }
    }

    /**
     * Change user password
     */
    public function changePassword($userId, $newPassword)
    {
        $user = $this->findById($userId);
        if (!$user) {
            return new \WP_Error('user_not_found', 'User not found');
        }
        // Use wp_update_user to ensure password is persisted immediately
        $update = \wp_update_user([
            'ID' => $userId,
            'user_pass' => $newPassword,
        ]);
        if (\is_wp_error($update)) {
            return $update;
        }
        // Clean caches explicitly
        \clean_user_cache($userId);
        return true;
    }

    /**
     * Verify user password
     */
    public function verifyPassword($userId, $password)
    {
        $user = $this->findById($userId);
        if (!$user) {
            return false;
        }

        return \wp_check_password($password, $user->user_pass, $userId);
    }

    /**
     * Verify email for user
     */
    public function verifyEmail($userId)
    {
        \update_user_meta($userId, 'email_verified', true);
        \update_user_meta($userId, 'email_verified_at', current_time('mysql'));
        return true;
    }
}
