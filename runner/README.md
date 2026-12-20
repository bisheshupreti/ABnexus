# Local Python/C runner

Actual code execution requires Docker Desktop with Linux containers. The rest of the app runs in XAMPP. No Python, GCC, Composer or Node installation is needed on Windows to run the project.

## Start

Run the application setup first; it creates `runner/.env` with a random token that matches `backend/config/local.php`. Keep both files private.

Double-click `start.cmd`, or use PowerShell:

```powershell
Set-Location 'D:\Project\ABnexus\runner'
docker compose --profile build build
docker compose up -d controller
& 'C:\xampp\php\php.exe' ..\tools\check.php
```

The worker service is a build target only. The controller starts a new `abnexus-worker:1.0` container for each test case. The controller is published at `127.0.0.1:5050`; it is not exposed to the local network.

To inspect problems:

```powershell
docker compose logs --tail=80 controller
docker image inspect abnexus-worker:1.0
```

To stop: double-click `stop.cmd` or run `docker compose down`. This does not delete database data.

## Test real execution

After setup and startup:

```powershell
& 'C:\xampp\php\php.exe' ..\tests\runner-smoke.php
```

This sends fixed, self-authored programs through the actual controller and checks Python, C, compiler failure, runtime failure, timeout, output limits and all method/language example pairs. It does not write student attempts or scores. This is also the required local Docker acceptance test because the supplied development environment could not run Docker.

## Execution contract

- Python 3.12 standard library; C17 compiled with GCC, `-O1 -Wall -Wextra`, linked with `-lm`.
- Bisection/False Position stdin: `a b tolerance max_iterations` followed by a newline.
- Newton stdin: `x0 tolerance max_iterations` followed by a newline.
- The equation is part of your source code. It is not passed in stdin.
- Print your answer on the last non-empty line. A label before the number is accepted (for example `Root = 1.52` or `y(0.5000) = 2.0488`): the last number(s) on that line are graded. Earlier explanatory output and prompts are allowed.
- A problem may define its own input order (for example `{x0} {y0} {h} {xn}`); the problem page shows it. Problems without one use the method's standard order above.
- Source up to 32 KB; input up to 4 KB; stdout and stderr up to 16 KB each.
- Execution: 3 seconds per case; compilation: up to 6 seconds, also subject to CPU/resource limits. Container deadline: 16 seconds. PHP request timeout: 25 seconds per case.
- Memory 256 MB, one CPU, at most 64 processes, 32 MB temporary workspace.

## Trust boundary

The **controller** is trusted application infrastructure and has access to Docker's socket. That access is powerful: never expose this API publicly or mount the socket in a submitted-program container. Its bearer token is held by PHP outside the public directory and never sent to the browser.

Each submitted program runs in a separate disposable container with no network, a non-root user, all capabilities dropped, no-new-privileges, a read-only base filesystem and a bounded temporary workspace. No host/project directory is mounted into the worker. The controller bounds the output it accepts and removes each job container in `finally`, even on errors. The worker kills remaining descendants after execution.

These controls reduce local execution risk; containers are not a proof against every kernel/runtime vulnerability. Keep Docker and its images maintained. For a public multi-user service, use a dedicated execution host and review resource quotas, isolation and abuse handling before deployment.

Changing `compose.yaml` resource settings does not change child job limits; job container limits are set explicitly in `controller/server.py`.

Reference: https://docs.docker.com/engine/security/ and https://docs.docker.com/engine/containers/resource_constraints/
