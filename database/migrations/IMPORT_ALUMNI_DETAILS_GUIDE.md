# 📥 Import Alumni Details - Quick Guide

## ✅ Step 1: Run Database Migration

**Copy and paste this SQL in phpMyAdmin:**

```sql
-- Add first_name column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `first_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student first name' AFTER `student_id`;

-- Add last_name column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `last_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Student last name' AFTER `first_name`;

-- Add course column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `course` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Course/Program name' AFTER `last_name`;

-- Add year_graduated column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `year_graduated` YEAR NULL DEFAULT NULL COMMENT 'Year of graduation' AFTER `course`;

-- Add birthdate column
ALTER TABLE `valid_student_ids` 
ADD COLUMN `birthdate` DATE NULL DEFAULT NULL COMMENT 'Date of birth' AFTER `year_graduated`;

-- Add index for searching
ALTER TABLE `valid_student_ids` 
ADD INDEX `idx_last_name` (`last_name`),
ADD INDEX `idx_year_graduated` (`year_graduated`);
```

---

## 📊 Step 2: Prepare Your Excel File

Your Excel file should have these columns in this exact order:

| Column A | Column B | Column C | Column D | Column E | Column F |
|----------|----------|----------|----------|----------|----------|
| **student_id** | **first_name** | **last_name** | **course** | **year_graduated** | **birthdate** |
| MA22014575 | Juan | Dela Cruz | BSIS | 2024 | 2000-05-15 |
| MA22014473 | Maria | Santos | BSIT | 2024 | 1999-12-20 |
| MA22014357 | Pedro | Garcia | BSCS | 2023 | 2001-03-10 |

### Column Details:
- **student_id** (Required): Format MA + 8 digits (e.g., MA22014575)
- **first_name** (Optional): Student's first name
- **last_name** (Optional): Student's last name
- **course** (Optional): Course/Program name (e.g., BSIS, BSIT, BSCS)
- **year_graduated** (Optional): 4-digit year (e.g., 2024)
- **birthdate** (Optional): **RECOMMENDED FORMAT: YYYY-MM-DD** (e.g., 2000-05-15)
  - Also accepts: DD/MM/YYYY (e.g., 15/05/2000) or MM/DD/YYYY (e.g., 05/15/2000)
  - **Important:** Use YYYY-MM-DD to avoid ambiguity between day and month!

---

## 📁 Step 3: Import Your File

1. Go to **Admin → Alumni Verification**
2. Click "**Import Student IDs**" button
3. Choose your Excel file (.xlsx) or CSV file (.csv)
4. Click "**Import**"

---

## 🎯 What Happens After Import

### The system will:
✅ Validate student ID format (MA + 8 digits)
✅ Validate year format (4 digits)
✅ Parse birthdate in various formats
✅ Store all information in database
✅ Display all details in the table
✅ Skip duplicates and invalid entries

### You'll see:
- Student ID
- Name (first_name + last_name)
- Course
- Year Graduated
- Birthdate
- Status (Available/Used)
- Registered By (who used this ID to register)

---

## 🔄 How This Helps Registration

When alumni register using their Student ID:
1. System checks if the ID is valid
2. **Pre-fills** registration form with:
   - First Name
   - Last Name
   - Course
   - Year Graduated
   - Birthdate
3. Alumni just need to verify and complete remaining fields
4. Makes registration **faster** and **more accurate**!

---

## 📝 Example Excel Template

Download or create an Excel file like this:

```
student_id    | first_name | last_name   | course | year_graduated | birthdate
MA22014575    | Juan       | Dela Cruz   | BSIS   | 2024          | 2000-05-15
MA22014473    | Maria      | Santos      | BSIT   | 2024          | 1999-12-20
MA22014357    | Pedro      | Garcia      | BSCS   | 2023          | 2001-03-10
MA22014358    | Ana        | Reyes       | BSBA   | 2023          | 2000-08-25
MA00000001    | Test       | User        | BSIS   | 2024          | 2000-01-01
```

**Save as:** `alumni_verification_list.xlsx`

---

## ⚠️ Common Issues & Solutions

### Issue: "Invalid student ID format"
**Solution:** Make sure ID is MA + 8 digits (e.g., MA22014575)

### Issue: "Invalid year format"
**Solution:** Year must be 4 digits (e.g., 2024, not 24)

### Issue: "Column already exists"
**Solution:** Migration already ran! You're good to go.

### Issue: Birthdate not showing or incorrect
**Solution:** 
- **Always use YYYY-MM-DD format** (e.g., 2000-05-15) to avoid confusion
- Dates like 12/01/2000 are ambiguous (Dec 1 or Jan 12?)
- Excel may auto-format dates - check your cell format is Text or use YYYY-MM-DD
- If Excel shows dates as numbers (e.g., 44562), format the column as "Date" before export

---

## 🚀 You're All Set!

After running the migration and importing your file:
1. All alumni details will be stored
2. Registration will be pre-filled
3. Alumni verification is faster
4. Less data entry errors

**Need the SQL again?** Check `add_alumni_details_to_student_ids.sql` file.
