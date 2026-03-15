# PingSend — Modern Bulk SMS Marketing Dashboard

PingSend is a sleek, minimalist, and feature-rich CRM and Bulk SMS marketing dashboard. Built with a focus on user experience and clean design, it provides businesses with the tools to manage contacts, create targeted campaigns, and track performance with ease.

![PingSend Dashboard Preview](https://via.placeholder.com/1200x600/0c0c0f/f97316?text=PingSend+Dashboard+Preview)

## ✨ Key Features

- **Dynamic Admin Profiles**: Personalized greetings and profile management for every admin user.
- **Robust Contact Management**: 
  - Advanced CSV Import/Export with support for nested tags and groups.
  - Interactive contact table with real-time status tracking.
  - Tag-based organization for surgical campaign targeting.
- **Smarter Campaign Creation**:
  - Live SMS preview with dynamic character count.
  - Reusable template library for marketing, transactional, and reminder messages.
  - Scheduling support for precision timing.
- **Global Settings & Compliance**:
  - Centralized SMS Provider configuration (Twilio, Vonage, etc.).
  - Built-in "Opt-out" footers and "STOP" reply auto-management for compliance.
- **Beautiful & Fast**:
  - Built with Tailwind CSS for a premium, responsive dark/light mode experience.
  - Extension-less URLs for a clean, professional appearance.
  - Real-time analytics charts using ApexCharts.

## 🚀 Tech Stack

- **Backend**: PHP 8.x (Monolithic API Architecture)
- **Database**: MySQL (PDO with Prepared Statements)
- **Frontend**: HTML5, Vanilla JavaScript, Tailwind CSS
- **Icons**: Lucide Icons
- **Charts**: ApexCharts

## 🛠️ Installation & Setup

### Prerequisites
- PHP 8.0 or higher
- MySQL / MariaDB
- Apache with `mod_rewrite` enabled (for pretty URLs)

### Setup Steps
1. **Clone the repository**:
   ```bash
   git clone git@github.com:mathewekuwam/pingsend.git
   cd pingsend
   ```

2. **Database Configuration**:
   - Open `index.php` and update the database connection credentials:
     ```php
     $host = '127.0.0.1';
     $user = 'root';
     $pass = 'your_password';
     ```
   - The application will automatically create the `pingsend` database and necessary tables upon first run.

3. **Web Server Configuration**:
   - Ensure your virtual host points to the `PingSend` directory.
   - The included `.htaccess` file handles the extension-less routing (e.g., `/auth` and `/dashboard`).

4. **Access the App**:
   - Open your browser and navigate to `http://localhost/PingSend/auth`.

## 📂 Project Structure

- `index.php`: The central router and API controller.
- `auth.html`: Handles login, registration, and password recovery.
- `dashboard.html`: The main dashboard containing all features (Contacts, Campaigns, etc.).
- `.htaccess`: URL rewriting rules for clean navigation.
- `.gitignore`: Ensures scratch and configuration files are not committed.

## 📄 License

Distributed under the MIT License. See `LICENSE` for more information.

---
*Developed with precision for modern marketing.*
