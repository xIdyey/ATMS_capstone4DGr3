# Account Suspension with Reason Feature

## Overview
This feature adds the ability for administrators to suspend user accounts with a required reason that is visible to the suspended user. This promotes transparency and accountability in the moderation process.

## Database Changes Required

### 1. Run the Migration SQL
Execute the SQL migration file to add the necessary columns to the `users` table:

```sql
-- File: add_suspension_reason.sql
-- Run this in your MySQL database (phpMyAdmin or command line)
```

**Location:** `database/migrations/add_suspension_reason.sql`

#### What it does:
- Adds `suspension_reason` (TEXT) - Stores the detailed reason for suspension
- Adds `suspended_by` (INT) - Tracks which admin performed the suspension
- Adds `suspended_at` (DATETIME) - Records when the suspension occurred
- Creates foreign key relationship to track the admin who suspended the account

### 2. Execute the Migration

**Option A: Using phpMyAdmin**
1. Open phpMyAdmin in your browser (usually http://localhost/phpmyadmin)
2. Select your database (e.g., `atms_db`)
3. Click on the "SQL" tab
4. Copy and paste the contents of `add_suspension_reason.sql`
5. Click "Go" to execute

**Option B: Using MySQL Command Line**
```bash
mysql -u root -p atms_db < database/migrations/add_suspension_reason.sql
```

**Option C: Using PowerShell (Windows with XAMPP)**
```powershell
cd C:\xampp\mysql\bin
.\mysql.exe -u root -p atms_db < "C:\xampp\htdocs\capstone-atms\database\migrations\add_suspension_reason.sql"
```

## Features Implemented

### 1. Admin Side (User Management)

#### Suspend User Modal
- **Location:** `admin/users.php`
- When an admin clicks "Suspend" on an active user, a modal appears requiring:
  - Detailed suspension reason (required field)
  - Confirmation before suspension
- Examples of valid reasons are provided in the modal

#### View Suspension Details
- For already suspended users, admins can view:
  - Suspension reason
  - Date and time of suspension
  - Admin who performed the suspension
- Accessible via "View Suspension Details" button in the actions dropdown

#### Visual Indicators
- Suspended users show a red "Suspended" badge
- Info icon next to suspended badge shows reason on hover
- Suspension details are logged in the activity log

### 2. Alumni/User Side

#### Login Page
- **Location:** `login.php`
- When a suspended user attempts to login:
  - Clear message: "Your account has been suspended"
  - Full suspension reason is displayed
  - Date of suspension is shown
  - Instructions to contact administrator
  - Login is prevented

#### Settings/Dashboard
- **Location:** `settings.php`
- If a user's account is suspended while logged in:
  - Large warning alert at the top of the settings page
  - Full suspension reason displayed
  - Date of suspension shown
  - Contact information for administrator
  - User can still access settings to view account info

### 3. Reactivation Process

#### Activating a Suspended Account
- Admin clicks "Activate" on a suspended user
- Upon activation:
  - Status changes to "active"
  - Suspension reason is cleared
  - `suspended_by` and `suspended_at` are reset to NULL
  - User can log in normally again
  - Activation is logged in activity log

## Usage Guide

### For Administrators

#### How to Suspend a User:
1. Go to **Admin → User Management**
2. Find the user you want to suspend
3. Click the "Actions" dropdown
4. Click "Suspend"
5. In the modal that appears:
   - Review the user information
   - Enter a detailed, professional reason for suspension
   - Click "Confirm Suspension"
6. The user will be suspended immediately

#### Best Practices for Suspension Reasons:
✅ **Good Examples:**
- "Multiple violations of community guidelines including posting inappropriate content on March 15 and 17, 2026."
- "Provided fraudulent graduation documents that could not be verified with the registrar's office."
- "Harassment of other alumni members reported by 3 different users."

❌ **Poor Examples:**
- "Bad behavior" (too vague)
- "Because I said so" (unprofessional)
- "idk" (not helpful)

#### How to View Suspension Details:
1. Find a suspended user (red "Suspended" badge)
2. Click the "Actions" dropdown
3. Click "View Suspension Details"
4. Modal shows complete suspension information

#### How to Reactivate a Suspended User:
1. Find the suspended user
2. Click "Actions" → "Activate"
3. Confirm the activation
4. User can now log in normally

### For Alumni/Users

#### What to Do If Your Account is Suspended:
1. You will see the suspension reason when trying to log in
2. Review the reason carefully
3. If you believe this is an error:
   - Contact the administrator at the email shown
   - Reference your account email and student ID
   - Explain why you believe the suspension is incorrect
4. Wait for the administrator to review your case

## Technical Details

### Database Schema Changes

```sql
ALTER TABLE `users`
ADD COLUMN `suspension_reason` TEXT NULL DEFAULT NULL,
ADD COLUMN `suspended_by` INT NULL DEFAULT NULL,
ADD COLUMN `suspended_at` DATETIME NULL DEFAULT NULL;
```

### Key Files Modified

1. **admin/users.php**
   - Added suspension modal
   - Added view suspension details modal
   - Updated suspend action to require reason
   - Updated activate action to clear suspension data
   - Added suspension info to user listing query

2. **login.php**
   - Added handling for suspended status
   - Displays suspension reason on login attempt

3. **settings.php**
   - Added suspension alert banner
   - Displays full suspension details if suspended
   - Shows contact information

### Security Considerations

- Suspension reasons are sanitized with `htmlspecialchars()` to prevent XSS
- Only admins can suspend/activate users
- All suspension actions are logged in the activity log
- Foreign key constraint ensures data integrity

## Testing the Feature

### Test Case 1: Suspend a User
1. Login as admin
2. Go to User Management
3. Suspend an active alumni account with reason: "Test suspension for feature verification"
4. Verify the user shows as suspended
5. Logout

### Test Case 2: Suspended User Login Attempt
1. Try to login with the suspended user's credentials
2. Verify suspension message and reason are displayed
3. Verify login is prevented

### Test Case 3: View Suspension Details
1. Login as admin
2. Find the suspended user
3. Click "View Suspension Details"
4. Verify all information is displayed correctly

### Test Case 4: Reactivate User
1. As admin, activate the suspended user
2. Verify status changes to active
3. Logout and login with the reactivated user
4. Verify login is successful

## Troubleshooting

### Issue: "Suspension reason is required" error
**Solution:** Make sure to enter a reason in the textarea before submitting the suspension form.

### Issue: Suspension details not showing
**Solution:** 
- Verify the database migration was run successfully
- Check if columns exist: `SELECT suspension_reason, suspended_by, suspended_at FROM users LIMIT 1;`
- Check browser console for JavaScript errors

### Issue: Modal not appearing
**Solution:**
- Ensure Bootstrap JavaScript is loaded
- Clear browser cache
- Check for JavaScript errors in console

## Future Enhancements

Potential improvements for this feature:
- Email notification to user when suspended
- Appeal system for suspended users
- Temporary suspensions with auto-expiry
- Suspension history/audit trail
- Multiple suspension categories
- Suspension templates for common reasons

## Support

For issues or questions about this feature:
- Check the activity logs in `admin/logs.php`
- Review database queries in the modified files
- Contact system administrator

---
**Version:** 1.0  
**Date:** March 17, 2026  
**Author:** System Development Team
