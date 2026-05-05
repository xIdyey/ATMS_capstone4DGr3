# 📥 How to Import the Suspension Reason SQL

## Quick Import (Easiest Method)

### Option 1: Using phpMyAdmin (Recommended)

1. **Open phpMyAdmin**
   - Go to: http://localhost/phpmyadmin
   
2. **Select Your Database**
   - Click on `atms_db` (or your database name) in the left sidebar

3. **Go to Import Tab**
   - Click the "Import" tab at the top

4. **Choose File**
   - Click "Choose File" button
   - Navigate to: `C:\xampp\htdocs\capstone-atms\database\migrations\add_suspension_reason.sql`
   - Select the file

5. **Click "Go"**
   - Wait for the import to complete
   - You should see: "Suspension reason migration completed successfully!"

6. **Done!** ✅
   - The suspension feature is now active in your database

---

## Option 2: Copy & Paste SQL

1. **Open phpMyAdmin**
   - Go to: http://localhost/phpmyadmin
   
2. **Select Your Database**
   - Click on `atms_db` in the left sidebar

3. **Open SQL Tab**
   - Click the "SQL" tab at the top

4. **Copy the SQL**
   - Open `add_suspension_reason.sql` in a text editor
   - Copy ALL the content (Ctrl+A, then Ctrl+C)

5. **Paste and Execute**
   - Paste into the SQL query box in phpMyAdmin
   - Click "Go"
   
6. **Done!** ✅

---

## Option 3: Command Line (Advanced)

```powershell
# Open PowerShell in the project directory
cd C:\xampp\htdocs\capstone-atms

# Run the migration
C:\xampp\mysql\bin\mysql.exe -u root -p atms_db < database\migrations\add_suspension_reason.sql
```

When prompted, enter your MySQL root password (usually empty for XAMPP).

---

## ✅ Verify Installation

After importing, verify the columns were added:

1. Go to phpMyAdmin
2. Select `atms_db` database
3. Click on the `users` table
4. Click "Structure" tab
5. Look for these new columns:
   - `suspension_reason`
   - `suspended_by`
   - `suspended_at`

If you see these columns, the migration was successful! 🎉

---

## 🔧 Troubleshooting

### "Column already exists" message
This is OK! The script checks if columns exist before adding them. If they already exist, it will skip adding them.

### "Foreign key constraint error"
This might happen if the foreign key already exists. You can safely ignore this message.

### "Access denied" error
Make sure you're logged in as a user with ALTER TABLE permissions (usually 'root').

---

## 📝 What This Migration Does

Adds 3 new columns to the `users` table:
- **suspension_reason** - Stores why the user was suspended
- **suspended_by** - Tracks which admin suspended the user
- **suspended_at** - Records when the suspension occurred

Also adds:
- An index on `suspended_by` for faster queries
- A foreign key constraint linking `suspended_by` to the admin user

---

## 🔄 Need to Re-import?

The SQL script is **safe to run multiple times**. It checks if columns already exist before adding them, so you won't get duplicate column errors.

---

## ✨ Next Steps

After importing:
1. Go to **Admin → User Management**
2. Try suspending a test user
3. Enter a reason when prompted
4. Verify the suspension details show correctly

That's it! The suspension reason feature is now fully functional.
