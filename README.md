# CRC Form Submissions Dashboard

A custom WordPress plugin that provides a secure, user-friendly frontend dashboard for viewing, filtering, reading, and exporting Elementor Pro form submissions. It is designed to be simple and intuitive, especially for non-technical administrators.

## Features

- **Frontend Dashboard**: View all Elementor Pro form submissions directly on the frontend using a simple shortcode `[crc_form_submissions_dashboard]`.
- **Clean Data Display**: Automatically maps Elementor's auto-generated field IDs (e.g., `field_3e75693`) to their human-readable labels (e.g., "First Name", "Email Address").
- **Smart Filtering**: Automatically hides empty fields and unlabeled technical fields (like acceptance checkboxes) from the submission details and CSV exports to keep the data clean and easy to read.
- **Advanced Search & Filtering**: 
  - Filter by Read/Unread status.
  - Filter by specific Form Name or Page.
  - Filter by Date Range (Today, Yesterday, Last 7 Days, Last 30 Days, This Month, Last Month).
  - Search by keyword (searches form name, page title, submission ID, or field values).
- **Export to CSV**: Download filtered submissions into a clean CSV file with human-readable column headers.
- **Bulk Actions**: Easily mark multiple submissions as read, unread, or delete them in bulk.
- **Action Logs**: View the success/failure status of actions performed on the form submissions (e.g., email sending, webhook triggers).
- **Access Control**: Restricts dashboard access to administrators or users with the custom `CRC Submission Viewer` role, ensuring data privacy.

## Installation

1. Upload the `crc-form-submissions-dashboard` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Add the shortcode `[crc_form_submissions_dashboard]` to any WordPress page where you want the dashboard to appear.

## Requirements

- WordPress 5.0 or higher.
- Elementor Pro (Form widget must be active and saving submissions to the database).

## Author
Hans Obena
