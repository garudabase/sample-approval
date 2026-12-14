import http from 'node:http';

const port = Number(process.env.PORT ?? 18000);

const adminUser = {
  id: '01900000-0000-7000-8000-000000000001',
  email: 'admin@garudabase.dev',
  full_name: 'Garuda Admin',
  status: 'active',
  mfa_enabled: true,
  email_verified: true,
  avatar_url: null,
  roles: ['ROLE_SUPER_ADMIN'],
  permissions: ['users:read', 'users:write', 'roles:read', 'roles:write', 'audit:read'],
};

const memberUser = {
  id: '01900000-0000-7000-8000-000000000002',
  email: 'member@garudabase.dev',
  full_name: 'Regular Member',
  status: 'active',
  mfa_enabled: false,
  email_verified: true,
  avatar_url: null,
  roles: ['ROLE_USER'],
  permissions: [],
};

const png1x1 = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
  'base64',
);

function readBody(req) {
  return new Promise((resolve) => {
    const chunks = [];
    req.on('data', (chunk) => chunks.push(chunk));
    req.on('end', () => resolve(Buffer.concat(chunks)));
  });
}

function sendJson(res, status, data) {
  res.writeHead(status, { 'Content-Type': 'application/json' });
  res.end(status === 204 ? undefined : JSON.stringify(data));
}

function resolveUser(req) {
  const auth = req.headers.authorization ?? '';
  if (auth === 'Bearer admin-token') return adminUser;
  if (auth === 'Bearer member-token') return memberUser;
  return null;
}

const server = http.createServer(async (req, res) => {
  const url = new URL(req.url ?? '/', `http://127.0.0.1:${port}`);
  const method = req.method ?? 'GET';
  const raw = await readBody(req);

  if (url.pathname === '/health/ready') {
    return sendJson(res, 200, { status: 'ok' });
  }

  if (url.pathname === '/api/v1/auth/register' && method === 'POST') {
    const body = JSON.parse(raw.toString() || '{}');
    return sendJson(res, 201, { id: '01900000-0000-7000-8000-000000000099', email: body.email });
  }

  if (url.pathname === '/api/v1/auth/login' && method === 'POST') {
    const body = JSON.parse(raw.toString() || '{}');
    if (body.email === adminUser.email) {
      if (body.mfaCode !== '123456') {
        return sendJson(res, 401, {
          error_code: 'auth.mfa_required',
          detail: 'Valid MFA code is required.',
        });
      }
      return sendJson(res, 200, { access_token: 'admin-token', refresh_token: 'admin-refresh' });
    }
    if (body.email === memberUser.email) {
      return sendJson(res, 200, { access_token: 'member-token', refresh_token: 'member-refresh' });
    }
    return sendJson(res, 401, { error_code: 'auth.invalid_credentials', detail: 'Invalid credentials.' });
  }

  if (url.pathname === '/api/v1/auth/logout' && method === 'POST') {
    res.writeHead(204);
    return res.end();
  }

  const user = resolveUser(req);
  if (!user) {
    return sendJson(res, 401, { error_code: 'auth.token_required', detail: 'Authentication token is required.' });
  }

  if (url.pathname === '/api/v1/auth/me') {
    if (method === 'GET') return sendJson(res, 200, user);
    if (method === 'PATCH') {
      const body = JSON.parse(raw.toString() || '{}');
      user.full_name = body.fullName ?? user.full_name;
      return sendJson(res, 200, user);
    }
    if (method === 'DELETE') {
      res.writeHead(204);
      return res.end();
    }
  }

  if (url.pathname === '/api/v1/auth/me/avatar') {
    if (method === 'POST') {
      user.avatar_url = '/api/v1/auth/me/avatar';
      return sendJson(res, 200, { avatar_url: user.avatar_url });
    }
    if (method === 'GET') {
      res.writeHead(200, { 'Content-Type': 'image/png' });
      return res.end(png1x1);
    }
  }

  if (url.pathname === '/api/v1/sessions') {
    if (method === 'GET') {
      return sendJson(res, 200, {
        sessions: [
          {
            id: '01900000-0000-7000-8000-000000000111',
            ip_address: '127.0.0.1',
            user_agent: 'Playwright Chromium',
            last_seen_at: new Date().toISOString(),
            expires_at: new Date(Date.now() + 86_400_000).toISOString(),
          },
        ],
      });
    }
    if (method === 'DELETE') {
      res.writeHead(204);
      return res.end();
    }
  }

  if (url.pathname === '/api/v1/admin/users' && method === 'GET') {
    if (!user.roles.includes('ROLE_SUPER_ADMIN')) {
      return sendJson(res, 403, { detail: 'Forbidden' });
    }
    return sendJson(res, 200, { users: [adminUser, memberUser], meta: { page: 1, total_pages: 1 } });
  }

  if (url.pathname === '/api/v1/roles' && method === 'GET') {
    if (!user.roles.includes('ROLE_SUPER_ADMIN')) {
      return sendJson(res, 403, { detail: 'Forbidden' });
    }
    return sendJson(res, 200, { roles: [{ id: '1', name: 'ROLE_SUPER_ADMIN', description: 'Full access', is_system: true, permissions: adminUser.permissions }] });
  }

  if (url.pathname === '/api/v1/audit-logs' && method === 'GET') {
    if (!user.roles.includes('ROLE_SUPER_ADMIN')) {
      return sendJson(res, 403, { detail: 'Forbidden' });
    }
    return sendJson(res, 200, { items: [], meta: { page: 1, total_pages: 1 } });
  }

  return sendJson(res, 404, { detail: `Unhandled ${method} ${url.pathname}` });
});

server.listen(port, '127.0.0.1', () => {
  console.log(`Mock backend listening on http://127.0.0.1:${port}`);
});
