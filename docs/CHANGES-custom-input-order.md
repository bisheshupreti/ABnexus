# Custom input order for code problems (v1.4)

## What changed
1. **Input order per code problem.** A code problem can now define the order of the values sent to a
   student's program, e.g. `{x0} {y0} {h} {xn}`. Problems without one behave exactly as before.
   - Values: any numeric field of the method (`{x0}`, `{y0}`, `{xn}`, `{n}`, `{a}`, `{b}`, `{tolerance}`, ...)
     plus `{h}`, which means `(xn - x0) / n`.
   - Separate values with spaces. Write `\n` for a new line.
   - Set it in **Admin → method → Code exercises → "Input order (optional)"**.
   - Students see the order on the code lab page ("Read the values in exactly this order").
2. **Labels allowed on the last line.** The grader now accepts `y(0.5000) = 2.0488` or `Root = 1.52`
   and grades the last number(s) on that line. A line of plain numbers works exactly as before.
3. **New ready-made problem** on Heun's method: *Modified Euler (read x0 y0 h x)* for `dy/dx = x^2 + y^2`.
   Tolerance 0.0001, so a program printing 4 decimals passes.

## Upgrade (nothing to run by hand)
Copy the files over your project. The first page load adds the `stdin_template` column to `code_problems`
and creates the Modified Euler problem (once). Your `backend/config/local.php`, `runner/.env`, accounts and
attempts are untouched. Fresh installs get the column from `database/abnexus.sql`.

## Changed files
- backend/lib/Upgrade.php (new), backend/bootstrap.php
- backend/lib/CodeSamples.php, backend/lib/Api.php, backend/lib/AdminApi.php, backend/lib/Catalogue.php
- database/abnexus.sql
- public/js/app.js, public/js/admin.js
- runner/README.md, docs/CHANGES-custom-input-order.md

## Notes
- "Load example" is turned off for a problem that has its own input order, because the generated example
  uses the method's standard order.
- Use `double` (not `float`) in C and set a tolerance that matches the decimals you print.
