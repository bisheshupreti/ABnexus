# ABnexus Admin and Developer Guide

Version 1.0

This guide is for you as the solo developer of ABnexus. It explains how to maintain the learning content, read and write mathematical notation, and implement another numerical method without rebuilding the whole application. The examples use your project folder, D:\Project\ABnexus, VS Code, XAMPP and MariaDB.

The main idea is simple: a lesson is database content, while a calculation engine is trusted program code. Admin Studio manages the lesson. PHP calculates and validates the authoritative result. JavaScript controls the browser display and graphs. A new method can reuse the shared pages and show its own combination of values, matrices, explanation steps, tables and graphs.

The three original methods remain the default student catalogue. A working two-equation engine is included as an extension example, but it is not published automatically. A second complete example, the composite trapezoidal rule, is supplied as source files that you can install by following this guide.

## 1 How to use this guide

Read Sections 2 to 5 before editing lessons. They explain Admin Studio, LaTeX, decimal places and the project files. Then work through Sections 6 to 10 while VS Code is open. Section 7 uses the included two-equation engine; Section 8 walks through installing an entirely new integration method. Sections 11 to 13 cover testing, deployment and common mistakes.

You do not have to memorize all the notation or code. Start with a draft lesson, copy a small working example, change one thing, preview it and test it. Keep your changes in a backup or Git commit before making the next extension.

| Task | Where you do it | Changes required |
| --- | --- | --- |
| Change theory or a formula | Admin Studio | Database content only |
| Add MCQs or worked examples | Admin Studio | Database content only |
| Add a lesson using an installed engine | Admin Studio | Select the engine and provide valid example inputs |
| Implement a new calculation | VS Code | PHP engine and registration |
| Add a graph | VS Code | JavaScript method module and registration |
| Change general appearance | VS Code | Shared CSS or page templates |
| Change how a new kind of answer is graded | VS Code | A grading adapter and its tests |

## 2 Manage content in Admin Studio

### 2 1 Open the correct portal

Start Apache and MySQL in XAMPP. Student login is http://localhost/ABnexus/login.php. Administrator login is http://localhost/ABnexus/admin-login.php. A normal registration always creates a student account. ADMIN_SETUP.cmd creates an administrator through the command line; there is no default administrator password.

The updated launcher finds PowerShell through its full Windows path. If you already have a student account and want to promote it, open Command Prompt and run this command, replacing the example email with your registered address:

```bat
"C:\xampp\php\php.exe" "D:\Project\ABnexus\tools\create-admin.php" --promote "your-email@example.com"
```

Sign out before using the admin portal. The promotion keeps the existing password and activity. The database role is checked on every admin request; changing a form or URL does not grant administrator access.

### 2 2 Create a draft method

Choose Add method. Enter a clear method name and category, such as Root Finding, Linear Equations or Numerical Integration. Category is a heading for the catalogue; it does not select the algorithm. Calculation engine selects the code that actually performs the calculation.

Choose Learning content and MCQs only if the algorithm has not been implemented. You can still create the theory, formulas, algorithm steps, worked explanations, questions and code samples. Students will not receive a pretend numerical solver for that lesson.

Keep Visibility at DRAFT while writing. PUBLISHED makes the method available to students; ARCHIVED hides it from the catalogue. Display order controls sorting, and Prefer on Overview moves the method ahead of unfeatured methods. Overview still shows a maximum of four cards. All published methods remain available on the full Methods page.

When you select an engine, its required inputs appear in Lesson example inputs. These are the inputs for the example shown in Learn. They are not the student's only allowed inputs. Saving validates this example through PHP; a failed example must be corrected before saving.

### 2 3 Write the lesson

The main formula field accepts LaTeX math directly. For Bisection you can enter this:

```text
x_n=\frac{a_n+b_n}{2}
```

Theory and intuition should explain the idea, assumptions and an example in simple language. Worked explanation should connect actual values to the formula. Convergence and limitations should say when the method is appropriate, what the error measure means and when it may fail. Put one practical application on each line in the applications field.

Give each algorithm step a short title, an explanation and optional mathematical notation. For example: title, Calculate the midpoint; explanation, Add the two current endpoints and divide their sum by two; math, x_n=\frac{a_n+b_n}{2}. Use the arrows to change step order. The renderer supplies step numbers automatically.

Write textbook math expands into a small notation guide with insert buttons. Click a text field first, then choose Fraction, Power, Subscript, Square root, Sum, Integral or Matrix. The inserted letters are placeholders; replace them with the actual variables. Formula fields receive raw math. Ordinary lesson text receives inline math delimiters automatically.

Preview lesson text shows how theory, worked explanation and convergence text will look to a student. The formula has its own live preview. Save method and lesson stores the current form; Ctrl + S also submits that form. The unsaved indicator reminds you when there are edits. Save before switching tabs. Open student lesson opens the published lesson in another tab.

### 2 4 Add the other learning content

| Admin tab | What to enter | Important behavior |
| --- | --- | --- |
| MCQs | Question, four options, correct option and explanation | Editing creates a new revision; older attempts retain their original answer key |
| Worked examples | Title, explanation and engine inputs | PHP calculates the result; the engine chooses its result presentation |
| Iteration exercises | Inputs, row limit and grading tolerances | Available only when the engine supports the existing numerical-cell exercise format |
| Coding exercises | Instructions, reference inputs and up to three test cases | Available only for an engine with the current code grading contract |
| Code samples | Language, title, explanation and source | Educational source text; it does not install an application engine |

An MCQ can contain mathematical notation in its question, options and explanation. Preview it before saving. A correct option is stored separately as A, B, C or D. The rendered appearance of an option does not determine the answer.

For a numerical worked example, write a useful explanation instead of only saying that the answer is correct. The saved result is shown below the explanation. For a lesson without an engine, use the explanation field to give the complete textual or formula-based solution.

Absolute grading tolerance is an allowed numerical distance from a reference value. Relative grading tolerance scales with the size of that value. The current cell and scalar-output graders allow the larger of these two limits. These are separate from solver stopping tolerance and from display decimal places.

Archive a question or exercise when you want to remove it from new practice. Existing attempts remain available. Archive a method to remove it from the student catalogue. Permanent deletion is permitted only for an archived method with no learner history or progress; used methods remain archived. Rerunning setup preserves your admin edits.

## 3 Understand and write mathematical notation

### 3 1 What LaTeX means here

LaTeX is a way to describe the appearance of mathematics using ordinary keyboard characters. ABnexus uses KaTeX to turn that text into a textbook-style formula. A backslash starts a command. Curly braces group the part that belongs to that command. This notation formats a formula; it does not calculate an answer.

The expression you asked about is:

```text
\frac{b_0-a_0}{2^n}
```

![A fraction with b zero minus a zero over two to the power n](guide-fraction.png)

Read it as: b subscript zero minus a subscript zero, all divided by two to the power n. In Bisection, a_0 and b_0 are the original interval endpoints, and n counts the midpoint being considered starting at one. The expression gives a bound on the midpoint's root error under the continuity and valid-bracket assumptions.

| Part | Meaning | Why it is there |
| --- | --- | --- |
| \frac | Draw a fraction | It takes two grouped arguments |
| {b_0-a_0} | Numerator or top | Original bracket width |
| {2^n} | Denominator or bottom | Two multiplied by itself n times |
| _0 | Subscript zero | A label for the initial value; it is not multiplication by zero |
| ^n | Superscript n | A power or exponent |
| { } | Grouping | Keeps several characters together as one argument |

For a_0=1, b_0=2 and n=3, the expression is (2-1)/2^3, which is 1/8 or 0.125. The slash in this explanation is keyboard arithmetic; the rendered lesson should use the stacked fraction. At the first midpoint the bound is half the original width; after each bracket update the next midpoint has half the previous bound.

### 3 2 Put math in the correct field

In Main formula and Math for this step, enter only the formula. In ordinary text fields, enclose inline math in \( and \). Use \[ and \] when you want a displayed formula on its own line. These delimiters tell the rich-text renderer where ordinary prose ends and mathematics begins.

```text
Main formula field:
\frac{b_0-a_0}{2^n}

Inside a sentence:
The error is bounded by \(\frac{b_0-a_0}{2^n}\).

On a separate line:
The midpoint is
\[x_n=\frac{a_n+b_n}{2}.\]
```

Do not surround formulas with dollar signs in admin content. This project's richText function recognizes the parenthesis and square-bracket delimiters shown above. Do not paste HTML tags to create layout; ordinary text is escaped. Use the supported notation and preview it.

### 3 3 A practical notation reference

| You want | Write this | How to read it |
| --- | --- | --- |
| A fraction | \frac{x}{y} | x divided by y |
| A long numerator | \frac{a+b}{c-d} | a plus b, over c minus d |
| A power | x^{n+1} | x to the power n plus one |
| A subscript | x_{n+1} | the next indexed x |
| Square root | \sqrt{x} | square root of x |
| Absolute value | \lvert x \rvert | magnitude of x |
| Less than or equal | x \leq y | x is at most y |
| Approximately equal | x \approx 1.521 | x is approximately 1.521 |
| Multiplication | a \times b | a times b |
| Greek symbols | \alpha, \tau, \varepsilon | alpha, tau and epsilon |
| Derivative | f'(x) | derivative of f at x |
| Summation | \sum_{i=1}^{n} x_i | add x_i for i from one to n |
| Integral | \int_a^b f(x)\,dx | integral of f between a and b |
| Words within math | \text{error} | typeset a word without italic variable spacing |
| Growing brackets | \left(\frac{x}{y}\right) | parentheses sized to the fraction |

Braces are especially important for multi-character powers and subscripts. x^n+1 means x to the power n, then plus one. x^{n+1} puts n+1 together in the exponent. Similarly, x_n+1 and x_{n+1} have different meanings.

A matrix uses ampersands to separate columns and two backslashes to separate rows. In the admin editor, type the following exactly; the two backslashes in the middle mean a new matrix row.

```text
\begin{bmatrix}
a & b \\
c & d
\end{bmatrix}
```

### 3 4 Formatting notation is not executable arithmetic

The formula field, equation input, JavaScript code and PHP code are different languages. Use each one's syntax. KaTeX does not evaluate the mathematical formula or turn it into an algorithm. The engine code must implement the calculation separately.

| Context | Square of x | Division | Purpose |
| --- | --- | --- | --- |
| Admin formula | x^2 | \frac{x}{y} | Appearance in a lesson |
| Solver equation input | x^2 | x/y | Parsed by ABnexus's expression parser |
| JavaScript calculation | x ** 2 | x / y | Executes arithmetic in the browser |
| PHP calculation | $x ** 2 | $x / $y | Executes arithmetic on the server |

In JavaScript and PHP, the ^ operator is not exponentiation; use ** for arithmetic powers. In the equation text field, the project's custom parser does accept ^. In ordinary admin text you normally type one backslash per command. In a JavaScript string literal, write two backslashes to produce one at runtime:

```javascript
const formula = '\\frac{x}{y}';
```

In JSON source, a backslash must also be escaped. The admin editor handles JSON encoding for you; do not double all your backslashes when typing into its fields. If a preview shows red text, check command spelling, balanced braces and matching delimiters first.

## 4 Decimal places and stopping rules

### 4 1 Why estimates can appear unchanged

Decimal places controls formatting. Tolerance controls a numerical stopping test. They answer different questions: how much should the student see, and how small must the residual and error measure become before the solver reports convergence?

For example, 1.5213623046875 and 1.5213775634765625 both round to 1.521 at three decimal places. Their internal difference is not zero. Bisection may therefore continue after several displayed estimates look the same. The exact first repeated row depends on the input function, bracket and tolerance.

ABnexus 1.2 explains this in Learn and Solver. The table highlights successive estimates whose rounded values match while their stored values differ. Show full precision reveals the stored values in that table. CSV exports keep unrounded numeric values. Displaying an error as 0.000 also does not mean that the internal error is exactly zero.

### 4 2 The current root solver rule

The three original engines accept an exact zero. Otherwise both tests must pass: absolute residual at the estimate must be at most tolerance, and the method's error measure must be at most tolerance multiplied by max(1, absolute estimate). Reaching the maximum iteration count without passing these tests is not success.

Bisection uses the current bracket half-width as its error measure. With a continuous function and a valid bracket, this bounds distance from the midpoint to a bracketed root. Newton–Raphson uses the absolute difference between successive estimates. False Position also uses that difference after the first step; its first row uses the initial bracket width. A small step alone does not prove accuracy, which is why the residual is also checked.

For three-decimal absolute rounding, half a unit in the last place is 0.0005. This can help choose an error target when a valid bound is available, but it is not a universal stopping rule for every function or method. The residual's scale depends on the function. ABnexus keeps a separate tolerance instead of silently changing it when the display precision changes.

### 4 3 Direct methods have their own controls

A direct two-equation calculation has no repeated root estimates. It checks the determinant and calculates the solution, so it does not show an iteration tolerance or an empty iteration table. The trapezoidal example uses a fixed number of panels. Its status means the chosen computation completed; it does not certify an unknown integration error. Each engine must explain its own success condition and limitations.

## 5 Know the project files

All paths are relative to the project folder. Only `public` is browser-accessible.

| Path | Responsibility |
| --- | --- |
| backend/lib/Engine.php | Base class for every calculation engine: fields, validation, registry entry, code-lab input |
| backend/lib/Matrix.php | Matrix and vector parsing and arithmetic shared by linear-algebra engines |
| backend/lib/Blocks.php | Builders for result blocks: metrics, matrices, steps, tables and charts |
| backend/lib/MethodRegistry.php | Loads engines, normalizes input, dispatches calculations |
| backend/lib/Numerics.php, Expression.php | The three original root finders and the safe expression parser |
| backend/methods/*.php | One class per engine; registry.php lists them |
| backend/lib/Catalogue.php | Adds the lessons in database/content/*.json once, on first setup |
| backend/lib/Api.php, AdminApi.php | Student API (history, scores, practice, code grading) and admin operations |
| backend/views/auth-page.php | Markup and scripts for sign-in, registration and password reset |
| public/js/app.js | Student pages |
| public/js/method-ui.js | Generated input forms, result blocks and the shared chart renderer |
| public/js/admin.js | Admin Studio |
| database/content.json | Original three lessons |
| database/content/*.json | Lessons for every later method |
| tests/ | engines.php (known answers) and samples.php (generated programs) |

A published method row stores an `engine_key` such as `gauss`. It is a stable internal identifier; renaming a lesson never renames its engine, and a key must not be reused for a different algorithm once history exists.

A calculation travels like this: the browser reads the form; the API checks the session and CSRF token; the registry loads the engine; the engine validates and computes; the API stores the result and awards points; the browser draws the returned blocks. The server never trusts a root, score or success flag from the browser.

## 6 The engine contract

### 6 1 What an engine declares

Extend `Engine` and provide:

| Method | Purpose |
| --- | --- |
| key(), name(), family() | Internal key, display name and category |
| fields() | The form: number, text, textarea (matrices) or select fields with labels, ranges and help text |
| defaults() | The values shown in a fresh form |
| solve(array $q) | The mathematics; returns the result described below |
| describe($q) | One line naming a problem, used in titles |
| stdin($q) | The text a student's program receives in the code lab |
| python($q), c($q) | The sample programs shown in the code lab |

Validation comes free from `fields()`: numbers are range-checked, whole-number fields reject fractions, selects accept only listed options. Override `check()` for cross-field rules such as "the vector must have as many entries as the matrix has rows". Use `LinearSystem` as the base for `Ax = b` methods and `IterativeLinear` for sweep-based solvers; they supply the matrix and right-hand-side fields, size checks, stdin and the standard result summary.

### 6 2 The result

`solve()` returns an array with:

- `status`: `converged`, `max_iterations` or `failed`, with a plain-language `message`
- `answer`: the list of numbers a student's program must print on its last line. Code lab compares this list, element by element, so one answer works for a root, a solution vector or a set of coefficients
- `blocks`: what the student sees, built with `Blocks::metrics`, `matrices`, `steps`, `table`, `plot` and so on
- `rows`, `columns`, `column_labels` (optional): a numeric table where each row has an integer `n`. This powers the practice tables; leave it out and practice is skipped for that method

Every number must be finite. The registry rejects results that contain NaN or INF, exceed 30 blocks or 1 MB.

### 6 2a Base classes to reuse

| Base class | Use it for | Examples |
| --- | --- | --- |
| Engine | Anything else | FixedPoint, LeastSquares |
| LinearSystem / IterativeLinear | Methods on Ax = b | GaussElimination, Jacobi |
| InterpolationEngine | A table of points and one value to estimate | Lagrange, FiniteDifference |
| FunctionEngine / Quadrature | A function f(x) typed by the student; Newton–Cotes integration | Trapezoidal, Romberg, Differentiation |
| OdeEngine | One-step initial-value methods; supply only `advance()` | Euler, Heun, RungeKutta4, TaylorSeries |

`OdeExpression` parses f(x, y) and, for boundary-value problems, f(x, y, z) where z is y′. It differentiates symbolically (used by the Taylor method) and can print an expression as Python or C source, so a sample program always contains the student’s own equation.

### 6 3 Charts

Charts need no JavaScript. `Blocks::plot($title, $traces, $layout)` takes Plotly traces; `Blocks::line()`, `Blocks::points()`, `Blocks::sample()` and `Blocks::errorPlot()` cover the common cases. The shared renderer in `method-ui.js` draws them.

### 6 4 Capabilities

`capabilities()` says whether a method offers the solver, practice tables and code lab. A method that cannot honestly support one (for example a method with no iteration table) returns `false` for it, and the page hides that tab instead of showing something broken.

## 7 A complete example: Jacobi iteration

`backend/methods/Jacobi.php` is the shortest full engine. It extends `IterativeLinear`, which handles input, the iteration loop, convergence tests, tables and charts. Jacobi itself supplies only the sweep (how one pass updates the unknowns), the update formula for the lesson card, and four lines of Python and C. `GaussSeidel.php` differs from it by a single line in `sweep()`.

Read `FixedPoint.php` for an engine written directly on `Engine`, including a hand-built chart, and `GaussElimination.php` for a direct method that records each elimination stage as a matrix.

## 8 Add a new method from start to finish

1. Create `backend/methods/MyMethod.php` extending `Engine` (or a family base class). Implement the methods in 6 1.
2. Add the class name to the `require_once` list and the `$engines` list in `backend/methods/registry.php`.
3. Write the lesson in a JSON file under `database/content/`. Copy an existing entry: theory, six or more algorithm steps with TeX, applications, convergence notes, six or more quiz questions, three worked examples, practice exercises and code problems. Each example, exercise and code problem is solved by your engine while setup runs; a problem that does not complete stops setup with its name.
4. Run `php tools/setup.php`. The method appears published. Run it once per installation: later edits in Admin Studio are never overwritten.
5. Add checks to `tests/engines.php`, then run `tests/engines.php` and `tests/samples.php`.

## 9 Add or customize graphs

### 9 1 Understand Plotly data and layout

Plotly draws the data you provide; it does not implement the numerical method. A trace contains x coordinates, y coordinates, a display mode and a name. data is an array of traces. layout controls axes, ranges and other presentation. A graph function returns these objects to the shared renderer.

```javascript
export function graph(result, key) {
    if (key !== 'my-graph') return null;
    return {
        data: [{
            x: [0, 1, 2],
            y: [0, 1, 4],
            type: 'scatter',
            mode: 'lines+markers',
            name: 'Example values',
            line: {color: '#087e76', width: 2}
        }],
        layout: {
            xaxis: {title: 'x'},
            yaxis: {title: 'f(x)'}
        }
    };
}
```

This small plotting example is schematic. Replace the arrays with computed values from result.data or validated result.input. Add a graph block with key my-graph in PHP to request this view. Several graph blocks can use different keys in the same module.

### 9 2 Choose a graph that explains the method

For root finding, show the function and current estimate, plus a tangent, secant or bracket when useful. For two linear equations, show both lines and their intersection. For integration, show sample points and the piecewise approximation. For an ODE method, a curve of the computed solution against the independent variable is often appropriate. Some methods need no graph at all.

Use null points or separate traces across undefined regions instead of drawing a line through a discontinuity. Give both axes meaningful labels and units where relevant. Use finite arrays of bounded length so an accidental huge input does not freeze the browser. The packaged Plotly basic bundle supports the existing scatter and line views; a new plot family may require changing the bundle and testing its availability.

### 9 3 Where the graph is mounted

blocksHTML in public/js/method-ui.js creates the graph container. drawBlockGraphs finds the registered method module, asks its graph function for the data and calls Plotly.react. It also supplies the selected decimal places for hover formatting. You normally do not edit public/index.php to add another method graph.

The existing root walkthrough remains in public/js/app.js because it includes method-specific iteration sliders and explanation text. If you add an iterative root engine, update that family adapter deliberately, or use a blocks-based graph that explains the new method. Do not assume that adding an engine key automatically adds tangent or bracket behavior.

## 10 HTML CSS and specialized displays

### 10 1 Reuse the shared pages first

PHP entry pages provide the page shell and authentication. JavaScript builds method forms and results inside the existing containers. Adding an engine with supported input fields and result blocks normally needs no new PHP page and no hand-written method HTML. Admin content supplies the educational text; the engine supplies numerical data.

Use public/css/extensions.css when refining the generic extension display or About page. Base application styles remain in public/css/app.css. Use a distinct class for a custom component and verify the layout at desktop and mobile widths. Do not put user-provided strings directly into innerHTML; use escapeHTML, richText or tex according to the content type.

### 10 2 Add a result block type only when necessary

Suppose a future method needs an interactive elimination sequence that cannot be expressed clearly as steps, matrices and tables. Define the data shape first, then add a branch in blocksHTML and a JavaScript controller for its interactions. Keep calculations and validation in the engine; the display should consume the saved data.

For example, an elimination view might store an array of stages, each containing a matrix, pivot position and row-operation explanation. The renderer could show Previous and Next buttons. It must handle zero stages, invalid stored data, long matrix values, keyboard controls and a narrow screen. Give new data shapes a version and preserve rendering of old saved results.

Avoid changing old result meanings. The current schema_version marks the result contract, and presentation selects the display family. If you remove an engine's graph module, historical numbers may still display but its graph cannot be drawn. Keep old renderer support while historical records depend on it.

### 10 3 Add another exercise format honestly

The current iteration grader compares individual numerical cells. It expects rows, column keys, row numbers and reference values. The current code runner feeds standard input to Python or C and checks the final scalar output against the trusted reference root. Those formats fit the three original root methods.

A vector-output method needs a parser for multiple outputs and a rule for comparing vectors. A symbolic answer needs a defined equivalence rule. A proof or free-text explanation needs a different assessment approach. Add validation, reference generation, feedback display, history storage and tests for the new contract before enabling its capability.

For current scalar code extensions, review backend/lib/CodeSamples.php and Api.php codeRun. Sample generation, stdin layout, reference values, output parsing and grading must agree. For a new method family, refactor these into method-specific callbacks rather than pretending every answer is a root. The supplied direct examples intentionally leave code and iteration capabilities disabled.

## 11 Test your new method

### 11 1 Begin with trusted small cases

Choose cases whose answers you can calculate by hand. Include a normal case, an exact or simple case, a boundary case and a failure case. Verify actual answers and residuals, not only that the status says success. For an iterative method, verify its rows, termination and maximum-step behavior too.

When both PHP and JavaScript compute, compare normalized inputs, status, answers and failure behavior. Small floating-point differences need appropriate comparison tolerances. Never round internal results merely to make the tests pass. Display formatting is a separate test.

The included checks run from Command Prompt with Node.js and XAMPP PHP:

```bat
cd /d D:\Project\ABnexus
set "ABNEXUS_PHP=C:\xampp\php\php.exe"
node tests/numerics.test.mjs
node tests/extensions.test.mjs
node tests/examples.test.mjs
```

The first suite checks the original engines and JS/PHP agreement. The second checks the direct two-equation example, including singular inputs and vertical-line graphs. The third checks the optional trapezoidal example files without publishing them.

### 11 2 Check the full student workflow

Create the lesson as a draft, save its worked example, then publish it. Sign in as a student. Confirm the method appears in the correct category and that Overview remains capped at four methods. Check the field labels, defaults and invalid-input messages. Solve a problem, change decimal places, reopen the saved result from History and inspect it on a mobile-width window.

Confirm that unsupported activities are unavailable and cannot be forced through API requests. Verify the graph represents the right quantities. Check formula previews for errors. Archive and restore the lesson, then confirm history remains intact. An administrator preview should not earn student points or appear in student rankings.

### 11 3 Inspect useful errors

Use the browser's developer tools Console for JavaScript errors and Network for failing API requests. Use the Apache/PHP error log for server details. Run PHP lint on a new engine before testing through the browser:

```bat
"C:\xampp\php\php.exe" -l "D:\Project\ABnexus\backend\methods\trapezoidal.php"
```

A 422 response usually means validation rejected the input. A 403 means authorization or CSRF checks rejected the request. A 500 means a server-side failure that should be diagnosed in the log. Do not fix these by disabling authentication, CSRF validation or numeric checks.

## 12 Install upgrades and preserve your work

Back up the project folder and MariaDB database before replacing application files. Keep backend/config/local.php and runner/.env private and preserve their installation values. Copy the updated source files into D:\Project\ABnexus. Keep your existing Apache alias pointing to public. Run SETUP.cmd when the release instructions call for migrations; rerunning it preserves existing admin content.

Version 1.2 needs no new database columns beyond the 1.1 schema. Inputs and results already use JSON, allowing a method to store different data shapes. New tables or columns should be added through an explicit migration when a future feature genuinely requires them.

Editing database/content.json does not overwrite an installed lesson on the next setup run. Use Admin Studio for content edits. If distributing new default content to existing users, write a new versioned seed migration that preserves existing history and custom edits. Do not change answer keys in place after attempts exist; create a new revision.

Store development changes in Git if possible, but exclude local.php, runner/.env, database dumps containing accounts, logs and session or rate files. The supplied .gitignore covers the normal private installation files. Test before publishing the method to students.

The application was checked here on Linux with PHP 8.3.6, MariaDB 10.11.14 and a headless Chrome browser. Your exact Windows/XAMPP/MariaDB 10.4.32 configuration still needs local verification. Docker execution remains a separate local check; the supplied runner smoke test is the way to verify it after starting Docker Desktop.

## 13 Troubleshooting and completion checklist

| Symptom | Likely cause | What to check |
| --- | --- | --- |
| New engine missing from Admin Studio | Not registered or PHP failed to load | PHP registry key, require path and PHP syntax |
| Lesson exists but has no solver | No engine selected | Method engine setting and successful save |
| Wrong input fields appear | Incorrect engine or descriptor | engine_key, presentation and fields |
| Graph placeholder has no graph | Missing browser module or key mismatch | JavaScript import, registry entry and graph key |
| Red formula preview | Invalid LaTeX | Braces, command spelling and delimiters |
| Repeated displayed estimates | Rounding hides internal differences | Tolerance explanation and full-precision toggle |
| A method asks for an irrelevant iteration table | Wrong capability or family adapter | Disable unsupported activity and select blocks presentation |
| Changes disappear on tab switch | Form was not saved | Unsaved indicator and Save button |
| Setup did not import edited seed text | Seed was already installed | Edit through Admin Studio or write a versioned content migration |
| Old result fails after code changes | Historical contract changed | Preserve old engine keys and result renderer behavior |

Before calling a new method finished, confirm that its algorithm, input validation, failure messages, result display, graphs, content, history and supported practice all work together. Check display rounding separately from stopping rules. Test at least one failure that should not be reported as success. Then publish the lesson.

## 14 Reference material

The application source is the reference for project-specific behavior. The following official documentation supports the notation and rendering used in this guide. The examples here are written for ABnexus rather than copied as a substitute for its code.

- KaTeX supported functions: https://katex.org/docs/supported
- KaTeX rendering options: https://katex.org/docs/options.html
- Plotly JavaScript line charts: https://plotly.com/javascript/line-charts/
- PHP callable functions: https://www.php.net/manual/en/language.types.callable.php

The complete examples are the engines in backend/methods/. backend/methods/linear_2x2.php is a small legacy engine kept only so that any method already attached to it keeps working. Keep this guide beside VS Code and follow the file paths as you work.
