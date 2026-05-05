<?php
/**
 * Validation Functions
 * Alumni Tracking Management System (ATMS)
 * 
 * Form and data validation utilities
 */

class Validator {
    private $errors = [];
    private $data = [];
    
    public function __construct($data = []) {
        $this->data = $data;
    }
    
    /**
     * Validate required field
     */
    public function required($field, $message = null) {
        if (!isset($this->data[$field]) || trim($this->data[$field]) === '') {
            $this->errors[$field] = $message ?? ucfirst($field) . ' is required.';
        }
        return $this;
    }
    
    /**
     * Validate email
     */
    public function email($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            if (!filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
                $this->errors[$field] = $message ?? 'Invalid email address.';
            }
        }
        return $this;
    }
    
    /**
     * Validate minimum length
     */
    public function minLength($field, $length, $message = null) {
        if (isset($this->data[$field])) {
            if (strlen($this->data[$field]) < $length) {
                $this->errors[$field] = $message ?? ucfirst($field) . " must be at least $length characters.";
            }
        }
        return $this;
    }
    
    /**
     * Validate maximum length
     */
    public function maxLength($field, $length, $message = null) {
        if (isset($this->data[$field])) {
            if (strlen($this->data[$field]) > $length) {
                $this->errors[$field] = $message ?? ucfirst($field) . " must not exceed $length characters.";
            }
        }
        return $this;
    }
    
    /**
     * Validate numeric
     */
    public function numeric($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            if (!is_numeric($this->data[$field])) {
                $this->errors[$field] = $message ?? ucfirst($field) . ' must be numeric.';
            }
        }
        return $this;
    }
    
    /**
     * Validate integer
     */
    public function integer($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            if (!filter_var($this->data[$field], FILTER_VALIDATE_INT)) {
                $this->errors[$field] = $message ?? ucfirst($field) . ' must be an integer.';
            }
        }
        return $this;
    }
    
    /**
     * Validate URL
     */
    public function url($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            if (!filter_var($this->data[$field], FILTER_VALIDATE_URL)) {
                $this->errors[$field] = $message ?? 'Invalid URL format.';
            }
        }
        return $this;
    }
    
    /**
     * Validate date
     */
    public function date($field, $format = 'Y-m-d', $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            $d = DateTime::createFromFormat($format, $this->data[$field]);
            if (!$d || $d->format($format) !== $this->data[$field]) {
                $this->errors[$field] = $message ?? 'Invalid date format.';
            }
        }
        return $this;
    }
    
    /**
     * Validate phone number
     */
    public function phone($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            $phone = preg_replace('/[^0-9]/', '', $this->data[$field]);
            if (strlen($phone) < 10 || strlen($phone) > 15) {
                $this->errors[$field] = $message ?? 'Invalid phone number.';
            }
        }
        return $this;
    }
    
    /**
     * Validate password strength
     */
    public function password($field, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            $password = $this->data[$field];
            $errors = [];
            
            if (strlen($password) < PASSWORD_MIN_LENGTH) {
                $errors[] = 'at least ' . PASSWORD_MIN_LENGTH . ' characters';
            }
            
            if (PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
                $errors[] = 'one uppercase letter';
            }
            
            if (PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
                $errors[] = 'one lowercase letter';
            }
            
            if (PASSWORD_REQUIRE_NUMBER && !preg_match('/[0-9]/', $password)) {
                $errors[] = 'one number';
            }
            
            if (PASSWORD_REQUIRE_SPECIAL && !preg_match('/[^A-Za-z0-9]/', $password)) {
                $errors[] = 'one special character';
            }
            
            if (!empty($errors)) {
                $this->errors[$field] = $message ?? 'Password must contain ' . implode(', ', $errors) . '.';
            }
        }
        return $this;
    }
    
    /**
     * Validate match (confirm password, etc.)
     */
    public function match($field, $match_field, $message = null) {
        if (isset($this->data[$field]) && isset($this->data[$match_field])) {
            if ($this->data[$field] !== $this->data[$match_field]) {
                $this->errors[$field] = $message ?? ucfirst($field) . ' and ' . $match_field . ' do not match.';
            }
        }
        return $this;
    }
    
    /**
     * Validate in array (enum values)
     */
    public function in($field, $allowed_values, $message = null) {
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            if (!in_array($this->data[$field], $allowed_values)) {
                $this->errors[$field] = $message ?? 'Invalid value for ' . $field . '.';
            }
        }
        return $this;
    }
    
    /**
     * Validate unique (check database)
     */
    public function unique($field, $conn, $table, $column = null, $exclude_id = null, $message = null) {
        $column = $column ?? $field;
        
        if (isset($this->data[$field]) && !empty($this->data[$field])) {
            $sql = "SELECT COUNT(*) as count FROM $table WHERE $column = ?";
            $params = [$this->data[$field]];
            $types = 's';
            
            if ($exclude_id) {
                $sql .= " AND id != ?";
                $params[] = $exclude_id;
                $types .= 'i';
            }
            
            $result = fetchOne($conn, $sql, $types, $params);
            
            if ($result && $result['count'] > 0) {
                $this->errors[$field] = $message ?? ucfirst($field) . ' is already taken.';
            }
        }
        return $this;
    }
    
    /**
     * Validate file upload
     */
    public function file($field, $allowed_types = [], $max_size = MAX_FILE_SIZE, $message = null) {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES[$field];
            
            // Check for upload errors
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $this->errors[$field] = $message ?? 'File upload error.';
                return $this;
            }
            
            // Check file size
            if ($file['size'] > $max_size) {
                $this->errors[$field] = $message ?? 'File size exceeds maximum allowed size.';
                return $this;
            }
            
            // Check file type
            if (!empty($allowed_types)) {
                $file_type = mime_content_type($file['tmp_name']);
                if (!in_array($file_type, $allowed_types)) {
                    $this->errors[$field] = $message ?? 'Invalid file type.';
                }
            }
        }
        return $this;
    }
    
    /**
     * Custom validation callback
     */
    public function custom($field, $callback, $message = null) {
        if (isset($this->data[$field])) {
            $result = call_user_func($callback, $this->data[$field]);
            if (!$result) {
                $this->errors[$field] = $message ?? 'Validation failed for ' . $field . '.';
            }
        }
        return $this;
    }
    
    /**
     * Check if validation passed
     */
    public function passes() {
        return empty($this->errors);
    }
    
    /**
     * Check if validation failed
     */
    public function fails() {
        return !$this->passes();
    }
    
    /**
     * Get all errors
     */
    public function errors() {
        return $this->errors;
    }
    
    /**
     * Get first error
     */
    public function firstError() {
        return !empty($this->errors) ? reset($this->errors) : null;
    }
    
    /**
     * Get error for specific field
     */
    public function error($field) {
        return $this->errors[$field] ?? null;
    }
    
    /**
     * Add custom error
     */
    public function addError($field, $message) {
        $this->errors[$field] = $message;
        return $this;
    }
}

/**
 * Quick validation helper functions
 */

/**
 * Validate email format
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate URL format
 */
function validateUrl($url) {
    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Validate phone number
 */
function validatePhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return strlen($phone) >= 10 && strlen($phone) <= 15;
}

/**
 * Validate date format
 */
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

/**
 * Validate password strength
 */
function validatePassword($password) {
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return false;
    }
    
    if (PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
        return false;
    }
    
    if (PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
        return false;
    }
    
    if (PASSWORD_REQUIRE_NUMBER && !preg_match('/[0-9]/', $password)) {
        return false;
    }
    
    if (PASSWORD_REQUIRE_SPECIAL && !preg_match('/[^A-Za-z0-9]/', $password)) {
        return false;
    }
    
    return true;
}

/**
 * Validate required field
 */
function validateRequired($value) {
    return !empty(trim($value));
}

/**
 * Validate minimum length
 */
function validateMinLength($value, $length) {
    return strlen($value) >= $length;
}

/**
 * Validate maximum length
 */
function validateMaxLength($value, $length) {
    return strlen($value) <= $length;
}

/**
 * Validate numeric
 */
function validateNumeric($value) {
    return is_numeric($value);
}

/**
 * Validate integer
 */
function validateInteger($value) {
    return filter_var($value, FILTER_VALIDATE_INT) !== false;
}

/**
 * Sanitize and validate student ID
 */
function validateStudentId($student_id) {
    // Remove any non-alphanumeric characters
    $student_id = preg_replace('/[^A-Za-z0-9\-]/', '', $student_id);
    
    // Check minimum length
    return strlen($student_id) >= 5;
}

/**
 * Validate year (batch year, etc.)
 */
function validateYear($year) {
    $current_year = date('Y');
    return is_numeric($year) && $year >= 1900 && $year <= ($current_year + 10);
}

/**
 * Validate file type
 */
function validateFileType($file, $allowed_types) {
    if (isset($file['tmp_name']) && file_exists($file['tmp_name'])) {
        $file_type = mime_content_type($file['tmp_name']);
        return in_array($file_type, $allowed_types);
    }
    return false;
}

/**
 * Validate file size
 */
function validateFileSize($file, $max_size = MAX_FILE_SIZE) {
    return isset($file['size']) && $file['size'] <= $max_size;
}

/**
 * Get password requirements message
 */
function getPasswordRequirements() {
    $requirements = [];
    
    $requirements[] = 'At least ' . PASSWORD_MIN_LENGTH . ' characters';
    
    if (PASSWORD_REQUIRE_UPPERCASE) {
        $requirements[] = 'One uppercase letter';
    }
    
    if (PASSWORD_REQUIRE_LOWERCASE) {
        $requirements[] = 'One lowercase letter';
    }
    
    if (PASSWORD_REQUIRE_NUMBER) {
        $requirements[] = 'One number';
    }
    
    if (PASSWORD_REQUIRE_SPECIAL) {
        $requirements[] = 'One special character';
    }
    
    return implode(', ', $requirements);
}
?>
