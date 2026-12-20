# ABnexus

**A web platform for learning, practising and coding Numerical Methods.**

ABnexus brings the whole Numerical Methods syllabus into one place. A student reads the theory, watches an algorithm run step by step, practises on iteration tables and quizzes, and then writes real Python or C code that is checked automatically. Administrators manage all learning content from a built-in studio, with no code changes.

It runs locally on Windows with XAMPP. Student code never runs inside PHP: it runs in disposable, network-less Docker containers.

---

## Contents

1. [Why ABnexus exists](#why-abnexus-exists)
2. [What it offers](#what-it-offers)
3. [Who can access what](#who-can-access-what)
4. [Supported methods](#supported-methods)
5. [How it works](#how-it-works)
6. [Security model](#security-model)
7. [Project structure](#project-structure)
8. [Getting started](#getting-started)
9. [Configuration reference](#configuration-reference)
10. [The code lab and how answers are graded](#the-code-lab-and-how-answers-are-graded)
11. [Testing](#testing)
12. [Extending the project](#extending-the-project)
13. [Troubleshooting](#troubleshooting)
14. [Deployment notes](#deployment-notes)

---

## Why ABnexus exists

Learning Numerical Methods usually means a textbook for the theory, a calculator for the iterations, and a separate compiler for the code. Nothing connects them, and there is no feedback on whether a hand calculation or a program is correct.

ABnexus connects these steps. The same method is taught, solved, practised and programmed in one place, and every answer is checked against a reference result produced by the platform's own algorithms.

## What it offers

**For students**

| Module | What you can do | Why it helps |
| --- | --- | --- |
| **Learn** | Read the theory, the algorithm as numbered steps, a worked explanation, and solved examples with Python and C code. | One consistent lesson structure for every method. |
| **Solver** | Enter an equation or data and get an iteration table, an interactive graph, an iteration slider and a CSV download of the table. | See exactly how the answer is reached, not only the answer. |
| **Practice** | Answer multiple-choice questions, fill in iteration tables (each cell is checked), or create your own problems. | Practise the hand method and get immediate feedback. |
| **Code lab** | Write Python or C in an in-browser editor and run it against the problem's test cases. | Turn the algorithm into working code and verify it. |
| **Progress** | Overview, attempt history, points and a leaderboard. | Track improvement and stay motivated. |

**For administrators (Admin Studio)**

- Create and edit lessons, algorithm steps, theory and formulas.
- Manage quiz questions, worked examples, iteration-table problems and code problems.
- Set per-problem grading tolerance and, for code problems, the exact order in which input values are sent to a student's program.
- Keep each lesson as a draft, published or archived, so unfinished work is never shown to students.

## Who can access what

| Role | Can access | Cannot access |
| --- | --- | --- |
| **Visitor** (not signed in) | Landing page, About page, registration, sign-in, password reset. | Any lesson, solver, practice or code lab. |
| **Student** | Learn, Solver, Practice, Code lab, own history, points, leaderboard, own account and own custom problems. | Admin Studio, other students' attempts and settings. |
| **Administrator** | Everything a student can, plus Admin Studio (separate sign-in at `admin-login.php`). | Nothing is hidden, but administrator accounts are created deliberately with `tools/create-admin.php`, never through public registration. |

Access to the system itself is limited in the same way:

| Component | Who can reach it | Why |
| --- | --- | --- |
| `public/` folder | The browser. This is the only folder served by Apache. | Keeps source, SQL files and settings off the web. |
| Database | PHP backend only. | Students never talk to the database directly. |
| Code runner | PHP backend only, on `127.0.0.1`, with a secret token. | Prevents anyone else from running code on your machine. |
| `backend/config/local.php`, `runner/.env` | The server only. Ignored by Git. | They hold passwords and keys. |

## Supported methods

Twenty-six methods across the numerical methods syllabus. Every method ships with a lesson, quiz questions, worked examples, practice problems, Python and C code-lab problems and a solver with step-by-step working and charts.

| Category | Methods |
| --- | --- |
| Root finding | Bisection, Regula Falsi (False Position), Newton–Raphson, Fixed-Point Iteration |
| Linear equations | Gauss Elimination, Gauss-Jordan Elimination, LU Decomposition, Jacobi, Gauss-Seidel, Power Method |
| Interpolation | Newton's Forward, Backward and Divided Difference, Lagrange |
| Regression | Least Squares (linear, quadratic, exponential, power, logarithmic) |
| Numerical integration | Trapezoidal Rule, Simpson's 1/3 and 3/8 Rules, Romberg Integration |
| Numerical differentiation | Forward, backward, central, five-point and second-derivative formulas |
| Ordinary differential equations | Euler, Taylor Series, Heun (Modified Euler), Runge-Kutta (RK4), Shooting Method |
| Partial differential equations | Laplace Equation (Liebmann / Gauss-Seidel with optional over-relaxation) |

All algorithms and expression parsers are written from scratch. Plotly only draws charts and CodeMirror only edits code; neither solves anything.

## How it works

```text
Browser ──► Apache (public/) ──► PHP backend ──► MariaDB
                                      │
                                      └──► Runner controller ──► Disposable Docker worker (Python / C)
```

1. The browser sends a request. The API checks the session and a CSRF token.
2. A **registry** finds the calculation engine for the method. The engine validates the input and computes the result.
3. Results, attempts and points are stored in MariaDB.
4. For code problems, the backend sends the student's program and input to the runner. The runner starts a fresh container, runs the program, returns its output and destroys the container.
5. The output is compared with the platform's own reference answer within a tolerance.

**Lesson content is stored in the database**, not read from files at runtime. The JSON files in `database/` are only the source the setup script loads into the database. To change a lesson later, use Admin Studio.

**Technology**

| Layer | Technology | Why |
| --- | --- | --- |
| Backend | PHP 8.1+ | Simple to host on XAMPP and easy for students to read. |
| Database | MariaDB | Reliable relational storage for users, content and attempts. |
| Frontend | Vanilla JavaScript and CSS | No build step and no framework to maintain. |
| Charts | Plotly.js (bundled) | Interactive graphs that work offline. |
| Code editor | CodeMirror (bundled) | In-browser editing for Python and C. |
| Maths display | KaTeX (bundled) | Fast, offline formula rendering. |
| Email | PHPMailer over SMTP | Registration codes and password reset. |
| Code execution | Docker | Strong isolation for untrusted student code. |

## Security model

| Concern | How it is handled |
| --- | --- |
| Running untrusted code | Executed only in disposable Docker containers with no network, no extra privileges, a non-root user, and limits of 1 CPU, 256 MB memory, 64 processes, a time limit and a 16 KB output limit per stream. PHP never executes student code. |
| Runner access | The controller listens on `127.0.0.1` only and requires a secret token. |
| Accounts | Email verification with a one-time code, hashed passwords, session ID regeneration at sign-in, and rate limiting on sign-in, code resend and password reset. |
| Requests | CSRF token on state-changing requests; SQL parameters are bound. |
| Roles | Student and administrator roles are enforced on the server. Administrators are created only from the command line. |
| Source and secrets | Only `public/` is web-accessible. Settings and keys are kept in files excluded from Git. |

## Project structure

```text
ABnexus/
├─ backend/
│  ├─ lib/        Shared PHP: API, admin API, calculation core, registry, seeding, upgrades, mail
│  ├─ methods/    One class per calculation engine, plus registry.php
│  ├─ views/      Sign-in, registration and password-reset pages
│  └─ config/     Settings; local.php holds private values and is not committed
├─ database/      Schema (abnexus.sql) and the lesson content used to seed the database
├─ docs/          Developer guide
├─ public/        The only web-accessible folder: pages, CSS, JavaScript, bundled libraries
├─ runner/        Docker controller and disposable Python/C workers
├─ tests/         Algorithm and generated-program tests
└─ tools/         Setup, health check and administrator creation
```

## Getting started

### 1. Requirements

- **XAMPP** with PHP 8.1 or newer, Apache and MariaDB. Enable the `mysqli`, `mbstring`, `curl` and `openssl` extensions in `php.ini`.
- **Docker Desktop** using Linux containers, for the code lab. On Windows, use the WSL 2 backend.
- A modern browser with JavaScript enabled.
- Internet access once, to build the Docker images. Plotly, CodeMirror and KaTeX are bundled, so normal use does not need a CDN.

Node.js and Composer are not required to run the app.

### 2. Place the project

Put the project at `D:\Project\ABnexus` so that `D:\Project\ABnexus\public\index.php` exists. Avoid nesting it as `ABnexus\ABnexus`.

### 3. Serve only the `public` folder

Add one block to the end of `C:\xampp\apache\conf\httpd.conf`, then restart Apache:

```apache
Alias /ABnexus "D:/Project/ABnexus/public"
<Directory "D:/Project/ABnexus/public">
    AllowOverride All
    Require all granted
</Directory>
```

Check the syntax with `C:\xampp\apache\bin\httpd.exe -t`. Never use the project root as the document root.

### 4. Create the database

Start **Apache** and **MySQL** in XAMPP, then run:

```powershell
Set-Location 'D:\Project\ABnexus'
& 'C:\xampp\php\php.exe' tools/setup.php
```

You should see **ABnexus setup complete**. Setup creates the tables, loads the lessons and problem banks, and generates the private keys. It is safe to run again: accounts, scores and attempts are never deleted.

If your database host, port or password differs from the XAMPP defaults, copy `backend/config/local.example.php` to `backend/config/local.php`, edit it, and run setup again. If `local.php` already exists, edit it instead; do not replace it.

### 5. Create an administrator

Run `ADMIN_SETUP.cmd`, or promote an existing account:

```powershell
& 'C:\xampp\php\php.exe' tools/create-admin.php --promote you@example.com
```

### 6. Configure email (for registration codes and password reset)

Add your Gmail details to `backend/config/local.php`:

```php
'mail_username'   => 'yourname@gmail.com',
'mail_password'   => 'your-16-character-app-password',
'mail_from_email' => 'yourname@gmail.com',
```

Use a Google **App Password** (turn on 2-Step Verification first). A normal Gmail password is rejected by Gmail's SMTP server.

### 7. Start the code runner

1. Open Docker Desktop and select **Linux containers**.
2. Double-click `runner\start.cmd` and wait for both images to build.
3. Verify everything:

```powershell
& 'C:\xampp\php\php.exe' tools/check.php
```

The last line should read **Code runner: OK**. More detail is in [`runner/README.md`](runner/README.md).

### 8. Open the app

Visit **http://localhost/ABnexus/** and register a student account. Administrators sign in at **http://localhost/ABnexus/admin-login.php**.

A good first walkthrough:

1. **Learn:** open Bisection and read the lesson.
2. **Solver:** keep `x^3-x-2`, `a=1`, `b=2`, tolerance `0.000001`, and calculate. The root should be about **1.5213797**.
3. **Practice:** answer a question, then fill in an iteration table.
4. **Code lab:** choose Python or C, load the example and run it.
5. **Leaderboard:** see your points.

## Configuration reference

Settings live in `backend/config/app.php` (defaults) and `backend/config/local.php` (your private overrides).

| Key | Default | Purpose |
| --- | --- | --- |
| `db_host`, `db_port`, `db_name` | `127.0.0.1`, `3306`, `abnexus` | Database connection. |
| `db_user`, `db_password` | `root`, empty | Database login. |
| `base_url` | empty | Detected automatically; set only for unusual hosting. |
| `secret` | generated by setup | Signs sessions and tokens. Keep private. |
| `runner_url` | `http://127.0.0.1:5050` | Where the code runner listens. |
| `runner_token` | generated by setup | Shared secret between PHP and the runner. |
| `code_timeout` | `25` | Seconds before a code run is abandoned. |
| `mail_host`, `mail_port` | `smtp.gmail.com`, `587` | SMTP server. |
| `mail_username`, `mail_password`, `mail_from_email` | empty | SMTP login and sender address. |
| `mail_from_name` | `ABnexus` | Sender name. |

The database and runner settings can also be set with environment variables: `ABNEXUS_DB_HOST`, `ABNEXUS_DB_PORT`, `ABNEXUS_DB_NAME`, `ABNEXUS_DB_USER`, `ABNEXUS_DB_PASSWORD`, `ABNEXUS_RUNNER_URL` and `ABNEXUS_RUNNER_TOKEN`.

## The code lab and how answers are graded

- A program receives its input on **standard input** (`scanf` or `input()`), prints its answer, and finishes. Prompts such as `Enter x:` are allowed in the output. The program cannot pause and wait for live typing.
- Each code problem defines **the order of the input values**, for example `x0 y0 h x`. The problem page shows that order, and the program must read the values in exactly that order. A problem without its own order uses the method's standard order.
- Only the **last non-empty line** of the output is graded. A label is allowed, so `Root = 1.52` or `y(0.5000) = 2.0488` is accepted and the last number on the line is read.
- The number is compared with the platform's reference answer within the problem's **tolerance**. Print enough decimals for that tolerance, and use `double` rather than `float` in C.
- Results are shown per test case, together with compiler and runtime errors.

## Testing

```powershell
& 'C:\xampp\php\php.exe' tests\engines.php   # every algorithm against hand-checked answers
& 'C:\xampp\php\php.exe' tests\samples.php   # runs each generated Python and C sample program
```

`samples.php` needs `python` on the PATH and, for the C programs, `gcc` (for example from MinGW). It reports any tool it cannot find.

## Extending the project

To add a numerical method:

1. Write one class in `backend/methods/` that extends `Engine` (or `LinearSystem` for `Ax = b` methods).
2. Register it in `backend/methods/registry.php`.
3. Describe its lesson in a JSON file under `database/content/`.
4. Run `php tools/setup.php`.

The form, validation, code-lab input and sample programs follow from the method's field list. See [`docs/DEVELOPER_GUIDE.md`](docs/DEVELOPER_GUIDE.md) for the full walkthrough, including how to write mathematical notation.

## Troubleshooting

| Symptom | Action |
| --- | --- |
| Database unavailable | Start MySQL in XAMPP and check the database settings in `backend/config/local.php`. |
| Undefined `mysqli` or `curl` function | Enable the extension in `C:\xampp\php\php.ini` and restart Apache. |
| "Email could not be sent" | Check that `mail_username`, `mail_password` and `mail_from_email` are set, and that the password is a Gmail App Password. The exact error is in `C:\xampp\apache\logs\error.log`, on the line starting `ABnexus mail error:`. |
| "Code execution is temporarily unavailable" | Start Docker Desktop, run `runner\start.cmd`, then `tools/check.php`. |
| Invalid runner token after a settings change | Run `tools/setup.php`, then `docker compose up -d --force-recreate controller` from the `runner` folder. |
| Port 5050 is already used | Change the port in `runner/compose.yaml` and `runner_url` in `local.php`, then recreate the controller. |
| An SQL or config file downloads in the browser | Apache is serving the project root. Point the alias at `public/` only and restart Apache. |
| 403 on the app | Make sure the `public` directory has `Require all granted` and the alias path is correct. |
| Practice table says "already graded" | Each attempt is submitted once. Start a new table to practise again. |

After setting up Apache, confirm these return **403 or 404** and never file contents:

```powershell
curl.exe --noproxy '*' -I 'http://localhost/ABnexus/database/abnexus.sql'
curl.exe --noproxy '*' -I 'http://localhost/ABnexus/backend/config/local.php'
```

## Deployment notes

ABnexus is built for a local project environment, not for public internet hosting. Keep the runner bound to `localhost`. Before any public deployment, add HTTPS, use a restricted database user instead of `root`, set up monitoring, and run the code execution service on separately hardened infrastructure.