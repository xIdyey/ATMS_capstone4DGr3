# BPC Logo Setup Instructions

## 📍 Logo Location Required

Your website is configured to display the **Bulacan Polytechnic College logo** in the following places:
- ✅ Guest/Public homepage header (top left)
- ✅ Logged-in user header (admin & alumni) - top navigation bar

## 🖼️ Logo File Requirements

**File Name:** `bpc-logo.png`  
**Location:** Place it in this folder → `public/images/`  
**Full Path:** `C:\xampp\htdocs\casptone-atms\public\images\bpc-logo.png`

### Image Specifications
- **Format:** PNG (with transparent background recommended)
- **Dimensions:** 
  - Minimum: 200x200 pixels
  - Recommended: 500x500 pixels or higher
  - The logo will auto-resize to fit
- **File Size:** Keep under 500KB for fast loading
- **Background:** Transparent PNG works best

## 🎨 Where to Get the Logo

1. **Official BPC Logo:** Contact your institution's administration or marketing department
2. **Download from BPC Website:** Check the official Bulacan Polytechnic College website
3. **Create/Edit:** Use a graphic design tool to prepare the logo in PNG format

## 📝 Steps to Add Logo

1. Get the BPC logo file (PNG format)
2. Rename it to: `bpc-logo.png`
3. Copy it to: `C:\xampp\htdocs\casptone-atms\public\images\`
4. Refresh your website - the logo should appear automatically!

## ✨ Current Behavior

**With Logo Present:**
- Logo displays in header next to "BULACAN POLYTECHNIC COLLEGE" text
- Looks professional and branded

**Without Logo (Current):**
- Only text displays, logo area is hidden (no broken image)
- Uses `onerror="this.style.display='none';"` fallback

## 🔧 Troubleshooting

**Logo not showing?**
1. Verify file name is exactly: `bpc-logo.png` (lowercase, no spaces)
2. Check file is in correct folder: `public/images/`
3. Clear browser cache (Ctrl+F5 or Cmd+Shift+R)
4. Check file permissions (should be readable)

**Logo too big/small?**
- The CSS automatically resizes it
- For homepage: 80x80px display size
- For logged-in header: 50x50px display size
- Original should be high resolution for quality

## 📏 Display Sizes

| Location | Display Size | Responsive |
|----------|-------------|------------|
| Guest Homepage Header | 80x80px | Yes |
| Logged-in Header (Admin/Alumni) | 50x50px | Yes |

---

**Need Help?** Contact your web developer or system administrator.
