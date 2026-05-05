# Registration Validation Testing Guide

## Overview
The registration form now includes automatic validation against the Alumni Verification (imported alumni data) with auto-fill functionality for Course and Year Graduated.

## How It Works

### 1. Data Import
- Admin imports alumni data via **Admin Panel > Alumni Management**
- CSV/Excel file should contain:
  - Student ID (required) - Format: MA + 8 digits
  - First Name
  - Last Name
  - Course
  - Year Graduated
  - Birthdate (Format: YYYY-MM-DD)

### 2. Registration Process
When a user registers:
1. User enters **Student ID** in the registration form
2. User enters **First Name**, **Last Name**, and **Birthdate**
3. System automatically verifies these fields against the imported alumni data
4. If verification succeeds:
   - ✅ Shows success message
   - 🎯 **Auto-fills Course/Program**
   - 🎯 **Auto-fills Batch Year** 
   - Shows "Auto-filled" badge for 5 seconds

### 3. Validation Rules
- Student ID must exist in the imported alumni database
- Student ID must not have been used for registration already
- First Name must match (case-insensitive)
- Last Name must match (case-insensitive)
- Birthdate must match exactly (YYYY-MM-DD format)

## Testing Steps

### Test Case 1: Successful Registration with Auto-fill
1. Import alumni data with sample record:
   ```csv
   student_id,first_name,last_name,course,year_graduated,birthdate
   MA12389001,juan,facundo,BSIS,2026,1989-11-16
   ```

2. Go to registration form: `http://localhost/capstone-atms/register.php`

3. Fill in the form:
   - Student ID: `MA12389001`
   - First Name: `juan` (or `Juan` - case insensitive)
   - Last Name: `facundo`
   - Birthdate: `1989-11-16`

4. **Expected Result:**
   - ✅ Green success alert: "Verification Successful!"
   - 🎯 Course/Program dropdown auto-filled with "BSIS"
   - 🎯 Batch Year dropdown auto-filled with "2026"
   - Green "Auto-filled" badges appear for 5 seconds

### Test Case 2: Failed Verification (Wrong Name)
1. Use same Student ID but different first name
2. **Expected Result:**
   - ❌ Red error alert: "Verification Failed"
   - Shows which field(s) don't match

### Test Case 3: Student ID Already Used
1. Complete registration with a Student ID
2. Try to register again with same Student ID
3. **Expected Result:**
   - ❌ Error: "This Student ID has already been used for registration"

### Test Case 4: Student ID Not Found
1. Enter a Student ID not in the imported data (e.g., `MA99999999`)
2. **Expected Result:**
   - ❌ Error: "Student ID not found in our records"

## Features Implemented

### Backend Changes (`ajax/verify_student_info.php`)
- ✅ Validates Student ID against `valid_student_ids` table
- ✅ Matches First Name, Last Name, Birthdate
- ✅ Returns course_id and year_graduated for auto-fill
- ✅ Handles cases with partial or no verification data

### Frontend Changes (`register.php`)
- ✅ Real-time automatic verification (1 second after typing stops)
- ✅ Auto-fills Course/Program dropdown when verified
- ✅ Auto-fills Batch Year dropdown when verified
- ✅ Visual feedback with "Auto-filled" badges
- ✅ Prevents form submission until verification completes
- ✅ Shows which fields were auto-filled in success message

### User Interface
- 📝 Updated info message explaining auto-fill feature
- ✅ Color-coded alerts (green=success, red=error, yellow=warning)
- 🎨 Smooth scroll to verification status
- ⏱️ Auto-hide validation checkmarks after 3 seconds

## Database Schema

The system uses the `valid_student_ids` table:
```sql
CREATE TABLE valid_student_ids (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id VARCHAR(10) UNIQUE NOT NULL,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    course VARCHAR(100),
    year_graduated YEAR,
    birthdate DATE,
    is_used BOOLEAN DEFAULT FALSE,
    used_by_user_id INT,
    used_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

## Troubleshooting

### Course not auto-filling?
- Check if the course in imported data matches a course in the `courses` table
- System matches by course name OR course code
- Check browser console for debug messages

### Verification always fails?
- Verify the imported data has correct format
- Names are case-insensitive but must match exactly (e.g., "Juan" vs "Juan ")
- Birthdate must be in YYYY-MM-DD format
- Check for extra spaces in imported data

### JavaScript not working?
- Open browser console (F12) and check for errors
- Verify `ajax/verify_student_info.php` is accessible
- Check network tab to see AJAX responses

## Sample Import File

Create a CSV file with this format:
```csv
student_id,first_name,last_name,course,year_graduated,birthdate
MA12389001,juan,facundo,BSIS,2026,1989-11-16
MA12389002,maria,santos,BSIT,2025,1990-05-20
MA12389003,pedro,reyes,BSCS,2024,1988-03-15
```

Upload via: **Admin Panel > Alumni Management > Import Student IDs**

## Security Features

✅ Student ID validation (format and existence)
✅ Prevents duplicate registrations
✅ Case-insensitive name matching
✅ Exact birthdate matching
✅ Form submission blocked until verification complete
✅ Server-side validation as final check

## Notes

- Verification happens automatically 1 second after user stops typing
- Auto-filled fields can be changed by the user if needed
- Course dropdown only auto-fills if course exists in database
- Year graduated auto-fills directly from imported data
- All alumni data should be imported before users can register
