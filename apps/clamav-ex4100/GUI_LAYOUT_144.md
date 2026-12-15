# WD 1.44 reference layout (user screenshot, 873 x 854 pixels)
Independent HTML/CSS reconstruction, not original WD PHP or JS.
Measurements are screenshot pixels, not verified vendor stylesheet values.

* Background #fafafa. Left edge 20px; separator right edge 788px (768px content width).
* Title and section labels approximately Arial 18px, labels/body 12px, buttons 11px.
* Separator y coordinates: 250, 361, 513, 702.
* Main buttons 28px tall; scan tabs 136/128/109px, 2px gaps.
* Form controls start at x155, labels occupy 127px with 8px gap.
* Update button width 173px; switch 102 x 28px.
* Idle screen hides cancel/status/report until applicable. Folder and type selection expand only on request.
* Update-before-scan toggle is persisted immediately.

Manual scan and update implementation remains a test candidate. Scheduled execution and quarantine are intentionally not implemented; this is not functional parity with the WD original. No files are automatically moved/deleted. Real WD dashboard rendering must be compared on device.
