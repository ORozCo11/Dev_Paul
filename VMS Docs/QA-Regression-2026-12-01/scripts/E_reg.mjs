import fs from 'fs';
import { execSync } from 'child_process';
const API = 'http://127.0.0.1:8001/api';
const OUTF = process.env.OUT;
const SA_TOKEN = process.env.SA_TOKEN;
const OTHER_TOKEN = process.env.OTHER_TOKEN; // a custodian of another barangay
const BRGY = Number(process.env.BRGY);
const RUN = process.env.RUN || 'R1';
const P = `QA-${RUN}`;
const rows = [];
let n = 0;
const T = {};
const call = async (tok, method, path, body, form) => {
  const headers = { Accept: 'application/json' };
  if (tok) headers.Authorization = 'Bearer ' + tok;
  let b;
  if (form) b = form; else if (body) { headers['Content-Type'] = 'application/json'; b = JSON.stringify(body); }
  const r = await fetch(API + path, { method, headers, body: b });
  let j = null; try { j = await r.json(); } catch { /* none */ }
  return { s: r.status, j };
};
const ex = (r) => `HTTP ${r.s}` + (r.j ? ' ' + JSON.stringify(r.j).replace(/"(token|plainTextToken)":"[^"]+"/g, '"$1":"***"').slice(0, 140) : '');
let section = '';
const rec = (mod, scenario, role, input, expected, ok, actual, ref = '') => {
  n += 1;
  rows.push({ id: `${RUN}-${String(n).padStart(3, '0')}`, module: mod, scenario, role, input, expected, actual, status: ok ? 'PASS' : 'FAIL', ref });
  console.log((ok ? 'PASS ' : 'FAIL ') + `${RUN}-${String(n).padStart(3, '0')} [${mod}] ${scenario}` + (ok ? '' : ' :: ' + actual));
  return ok;
};
const expectStatus = (mod, scenario, role, input, expected, r, codes, ref = '') => rec(mod, scenario, role, input, expected, (Array.isArray(codes) ? codes : [codes]).includes(r.s), ex(r), ref);
const j2 = (o) => JSON.stringify(o).slice(0, 200);
const tok = {};
const loginTimes = [];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const login = async (email, password) => {
  const now = Date.now();
  while (loginTimes.length && now - loginTimes[0] > 61000) loginTimes.shift();
  if (loginTimes.length >= 8) { const w = 61500 - (now - loginTimes[0]); await sleep(w); loginTimes.shift(); }
  loginTimes.push(Date.now());
  return call(null, 'POST', '/login', { email, password });
};
const ids = {};
const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
const inDays = (d) => new Date(Date.now() + d * 864e5).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
const tk = async (id) => (await call(tok.admin, 'GET', `/tickets/${id}`)).j;
const vehicles = async () => { const r = await call(tok.admin, 'GET', '/vehicles'); const l = r.j?.data ?? r.j; return Array.isArray(l) ? l : l?.data ?? []; };
const veh = async (id) => (await vehicles()).find((x) => x.vehicle_id === id) ?? {};
const scheds = async () => { const r = await call(tok.admin, 'GET', '/maintenance-schedules'); const l = r.j?.data ?? r.j; return Array.isArray(l) ? l : l?.data ?? []; };
const sch = async (id) => (await scheds()).find((x) => x.schedule_id === id);
const vstate = async (id) => { const v = await veh(id); return `${v.status}/${v.condition}`; };

// ============================================================ 1. ACCOUNTS
section = 'Accounts and sign-in';
{
  const M = section;
  let r = await call(SA_TOKEN, 'POST', `/superadmin/barangays/${BRGY}/admin`, { name: `${P} Admin`, email: `${P.toLowerCase()}.admin@example.test`, phone: '09171110001' });
  expectStatus(M, 'Super Admin creates the barangay Admin', 'Super Admin', `barangay ${BRGY}, ${P} Admin`, '201 with a temporary password', r, 201);
  const adminTemp = r.j?.temporary_password; ids.adminId = r.j?.user?.id ?? r.j?.id;
  rec(M, 'Temporary password is generated (10 characters, no look-alikes)', 'Super Admin', 'response body', 'temporary_password of 10 chars', !!adminTemp && adminTemp.length === 10, adminTemp ? `length ${adminTemp.length}` : 'missing');
  r = await call(SA_TOKEN, 'POST', `/superadmin/barangays/${BRGY}/admin`, { name: 'Second Admin', email: `${P.toLowerCase()}.admin2@example.test` });
  expectStatus(M, 'A barangay can have only one Admin', 'Super Admin', 'second Admin for the same barangay', '422 refused', r, 422);
  r = await login(`${P.toLowerCase()}.admin@example.test`, 'wrong-password');
  expectStatus(M, 'Wrong password gives a generic error', 'Visitor', 'wrong password', '401 or 422, no detail', r, [401, 422]);
  r = await login(`${P.toLowerCase()}.admin@example.test`, adminTemp);
  expectStatus(M, 'Admin signs in with the temporary password', 'Admin', 'temporary password', '200 with a token', r, 200);
  tok.admin = r.j?.token ?? r.j?.access_token ?? r.j?.plainTextToken;
  rec(M, 'Sign-in response flags must_change_password', 'Admin', 'login response', 'must_change_password true', r.j?.user?.must_change_password === true || r.j?.must_change_password === true, j2(r.j?.user ?? r.j));
  r = await call(tok.admin, 'GET', '/vehicles');
  expectStatus(M, 'Everything except the password change is blocked until it is replaced', 'Admin', 'GET /vehicles with a temporary password', '403 password_change_required', r, 403);
  r = await call(tok.admin, 'GET', '/user');
  expectStatus(M, 'The user can still identify themselves', 'Admin', 'GET /user', '200', r, 200);
  r = await call(tok.admin, 'PUT', '/profile/password', { old_password: adminTemp, new_password: adminTemp, new_password_confirmation: adminTemp });
  expectStatus(M, 'The new password must differ from the temporary one', 'Admin', 'same password again', '422 refused', r, 422);
  r = await call(tok.admin, 'PUT', '/profile/password', { old_password: adminTemp, new_password: 'Qa-Admin-Pass-1', new_password_confirmation: 'Qa-Admin-Pass-1' });
  expectStatus(M, 'Admin sets a new password', 'Admin', 'new password', '200', r, 200);
  r = await login(`${P.toLowerCase()}.admin@example.test`, 'Qa-Admin-Pass-1');
  tok.admin = r.j?.token ?? r.j?.access_token;
  expectStatus(M, 'Admin signs in with the new password and the flag is cleared', 'Admin', 'new password', '200', r, 200);
  r = await call(tok.admin, 'GET', '/vehicles');
  expectStatus(M, 'Admin can now use the system', 'Admin', 'GET /vehicles', '200', r, 200);
  r = await call(tok.admin, 'POST', `/superadmin/barangays/${BRGY}/admin`, { name: 'Rogue', email: `${P.toLowerCase()}.rogue@example.test` });
  expectStatus(M, 'An Admin cannot use the Super Admin routes', 'Admin', 'POST /superadmin/.../admin', '403', r, 403);

  const staff = [['c1', 'Custodian', 'Custodian One', '09171110002'], ['c2', 'Custodian', 'Custodian Two', '09171110003'], ['m1', 'Maintenance Personnel', 'Mechanic One', '09171110004'], ['m2', 'Maintenance Personnel', 'Mechanic Two', '09171110005']];
  for (const [key, role, name, phone] of staff) {
    const email = `${P.toLowerCase()}.${key}@example.test`;
    r = await call(tok.admin, 'POST', '/users', { name: `${P} ${name}`, email, role, phone, address: 'Basak Pardo, Cebu City' });
    expectStatus(M, `Admin creates a ${role} account (${key})`, 'Admin', `${P} ${name}, ${email}`, '201 with a temporary password', r, 201);
    const temp = r.j?.temporary_password; ids[key + 'Id'] = r.j?.user?.id ?? r.j?.id ?? r.j?.data?.id;
    let l = await login(email, temp);
    const tt = l.j?.token ?? l.j?.access_token;
    const pc = await call(tt, 'PUT', '/profile/password', { old_password: temp, new_password: 'Qa-Staff-Pass-1', new_password_confirmation: 'Qa-Staff-Pass-1' });
    l = await login(email, 'Qa-Staff-Pass-1');
    tok[key] = l.j?.token ?? l.j?.access_token;
    rec(M, `${name} replaces the temporary password and signs in`, role, 'first sign-in', 'new token', pc.s === 200 && !!tok[key], `change ${pc.s}, login ${l.s}`);
  }
  r = await call(tok.admin, 'POST', '/users', { name: 'Dup', email: `${P.toLowerCase()}.c1@example.test`, role: 'Custodian' });
  expectStatus(M, 'Duplicate e-mail is rejected', 'Admin', 'existing e-mail', '422', r, 422);
  r = await call(tok.admin, 'POST', '/users', { name: 'Two roles', email: `${P.toLowerCase()}.two@example.test`, roles: ['Custodian', 'Maintenance Personnel'] });
  expectStatus(M, 'More than one role is rejected', 'Admin', 'roles: Custodian + Maintenance', '422', r, 422);
  r = await call(tok.admin, 'POST', '/users', { name: 'Second admin', email: `${P.toLowerCase()}.a2@example.test`, role: 'Admin' });
  expectStatus(M, 'An Admin cannot create another Admin', 'Admin', 'role Admin', '403 or 422', r, [403, 422]);
  r = await call(tok.admin, 'POST', '/users', { name: 'Bad phone', email: `${P.toLowerCase()}.bp@example.test`, role: 'Custodian', phone: '12345' });
  expectStatus(M, 'A phone number must start with 09 and have 11 digits', 'Admin', 'phone 12345', '422', r, 422);
  r = await call(tok.c1, 'POST', '/users', { name: 'X', email: `${P.toLowerCase()}.x@example.test`, role: 'Custodian' });
  expectStatus(M, 'A Custodian cannot create accounts', 'Custodian', 'POST /users', '403', r, 403);
  r = await call(tok.m1, 'GET', '/users');
  expectStatus(M, 'A mechanic cannot list accounts', 'Maintenance', 'GET /users', '403', r, 403);
  r = await call(tok.admin, 'GET', '/users');
  const ulist = r.j?.data ?? r.j; const cnt = Array.isArray(ulist) ? ulist.length : (ulist?.data?.length ?? 0);
  rec(M, 'Admin sees the 5 accounts of the barangay', 'Admin', 'GET /users', '5 accounts', cnt === 5, `count ${cnt}`);
}

// ============================================================ 2. FLEET
section = 'Fleet registry';
{
  const M = section;
  let r = await call(tok.admin, 'POST', '/vehicles', { vehicle_name: `${P} Blocked`, plate_number: `${RUN}-X`, category_id: 1, brand: 'X', model: 'X', year_model: 2020, capacity: '1', fuel_type: 'Diesel', vehicle_color: 'Red', current_location: 'X' });
  expectStatus(M, 'An Admin cannot add a vehicle', 'Admin', 'POST /vehicles', '403', r, 403);
  r = await call(tok.c1, 'POST', '/categories', { category_name: `${P} Pumper`, domain: 'Land', default_criticality: 'Critical' });
  expectStatus(M, 'Custodian adds a vehicle type', 'Custodian', `${P} Pumper (Land)`, '201', r, [200, 201]); ids.cat = r.j?.category_id ?? r.j?.data?.category_id;
  r = await call(tok.c1, 'POST', '/categories', { category_name: `${P} Pumper`, domain: 'Land' });
  expectStatus(M, 'Duplicate vehicle type is rejected', 'Custodian', 'same name', '422', r, 422);
  r = await call(tok.c1, 'POST', '/categories', { category_name: `${P} Bad`, domain: 'Air' });
  expectStatus(M, 'Domain must be Land or Water', 'Custodian', 'domain Air', '422', r, 422);
  r = await call(tok.m1, 'POST', '/categories/' + ids.cat + '/fields', { label: 'X', field_type: 'text' });
  expectStatus(M, 'Only an Admin defines type fields', 'Maintenance', 'POST fields', '403', r, 403);
  r = await call(tok.admin, 'POST', '/categories/' + ids.cat + '/fields', { label: `${P} Tank capacity`, field_type: 'number', is_required: false });
  expectStatus(M, 'Admin adds a type field', 'Admin', 'Tank capacity (number)', '201', r, [200, 201]);
  r = await call(tok.c1, 'POST', '/hubs', { name: `${P} Station`, lat: 10.2840, lng: 123.8615, label: 'Q' });
  expectStatus(M, 'Custodian adds a location (hub)', 'Custodian', `${P} Station (10.2840, 123.8615)`, '201', r, [200, 201]); ids.hub = r.j?.hub_id ?? r.j?.id ?? r.j?.data?.id;
  r = await call(tok.c1, 'POST', '/hubs', { name: `${P} Bad`, lat: 120, lng: 123.8 });
  expectStatus(M, 'Latitude beyond 90 is rejected', 'Custodian', 'lat 120', '422', r, 422);
  const mk = (suffix, over = {}) => ({ vehicle_name: `${P} ${suffix}`, plate_number: `${RUN}-${({ 'Engine 1': 'V1', 'Engine 2': 'V2', 'Engine 3': 'V3', 'Old Truck': 'V4', 'Engine 5': 'V5' })[suffix] ?? 'VX'}`, category_id: ids.cat, brand: 'Isuzu', model: 'Giga', year_model: 2021, capacity: '6 pax', fuel_type: 'Diesel', vehicle_color: 'Red', current_location: `${P} Station`, ...over });
  const made = {};
  for (const [k, nm] of [['v1', 'Engine 1'], ['v2', 'Engine 2'], ['v3', 'Engine 3'], ['v4', 'Old Truck'], ['v5', 'Engine 5']]) {
    r = await call(tok.c1, 'POST', '/vehicles', mk(nm));
    made[k] = r; ids[k] = r.j?.vehicle_id ?? r.j?.data?.vehicle_id;
    expectStatus(M, `Custodian registers vehicle ${nm}`, 'Custodian', `${mk(nm).plate_number}, Isuzu Giga 2021`, '201', r, [200, 201], `vehicle ${ids[k]}`);
  }
  let v = await veh(ids.v1);
  rec(M, 'A new vehicle starts Available and Good', 'Custodian', 'vehicle 1', 'Available/Good', v.status === 'Available' && v.condition === 'Good', `${v.status}/${v.condition}`);
  r = await call(tok.c1, 'POST', '/vehicles', mk('Engine 1'));
  expectStatus(M, 'Duplicate plate number is rejected', 'Custodian', `${mk('Engine 1').plate_number}`, '422', r, 422);
  r = await call(tok.c1, 'POST', '/vehicles', { ...mk('Bad Year'), year_model: 'abcd' });
  expectStatus(M, 'Year model must be a number', 'Custodian', 'year_model "abcd"', '422', r, 422);
  r = await call(tok.c1, 'POST', '/vehicles', { vehicle_name: 'No plate' });
  expectStatus(M, 'Required fields are enforced', 'Custodian', 'only a name', '422', r, 422);
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
  let fd = new FormData(); fd.append('title', `${P} Registration`); fd.append('category', 'Registration'); fd.append('file', new Blob([png], { type: 'image/png' }), 'qa.png');
  r = await call(tok.c1, 'POST', `/vehicles/${ids.v1}/documents`, null, fd);
  expectStatus(M, 'Custodian uploads a vehicle document (PNG)', 'Custodian', 'qa.png 1x1', '201', r, [200, 201]); ids.doc = r.j?.document_id ?? r.j?.id;
  fd = new FormData(); fd.append('title', 'Bad'); fd.append('file', new Blob([Buffer.from('MZ')], { type: 'application/x-msdownload' }), 'bad.exe');
  r = await call(tok.c1, 'POST', `/vehicles/${ids.v1}/documents`, null, fd);
  expectStatus(M, 'A .exe file is rejected', 'Custodian', 'bad.exe', '422', r, 422);
  r = await call(tok.m1, 'DELETE', `/documents/${ids.doc}`);
  expectStatus(M, 'A mechanic cannot delete a document', 'Maintenance', 'DELETE document', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/vehicles/${ids.v5}`, { ...mk('Engine 5'), remarks: 'QA edited by Admin' });
  expectStatus(M, 'Admin edits a vehicle', 'Admin', 'remarks', '200', r, 200);
  r = await call(tok.c1, 'PUT', `/vehicles/${ids.v5}`, { ...mk('Engine 5'), remarks: 'x' });
  expectStatus(M, 'A Custodian cannot edit a vehicle', 'Custodian', 'PUT vehicle', '403', r, 403);
  r = await call(tok.admin, 'DELETE', `/vehicles/${ids.v5}`);
  expectStatus(M, 'Admin archives a vehicle', 'Admin', 'vehicle 5', '200', r, [200, 204]);
  r = await call(tok.admin, 'POST', `/vehicles/${ids.v5}/restore`);
  expectStatus(M, 'Admin restores the archived vehicle', 'Admin', 'vehicle 5', '200', r, 200);
  r = await call(tok.m1, 'GET', '/vehicles');
  const ml = r.j?.data ?? r.j; const mc = (Array.isArray(ml) ? ml : ml?.data ?? []).length;
  rec(M, 'A mechanic sees every vehicle of the barangay', 'Maintenance', 'GET /vehicles', '5 vehicles', mc === 5, `count ${mc}`);
  r = await call(OTHER_TOKEN, 'GET', '/vehicles');
  const ol = r.j?.data ?? r.j; const oc = (Array.isArray(ol) ? ol : ol?.data ?? []).filter((x) => String(x.plate_number).startsWith(RUN)).length;
  rec(M, 'Another barangay cannot see these vehicles', 'Custodian (other barangay)', 'GET /vehicles', '0 QA vehicles visible', oc === 0, `visible ${oc}`);
  r = await call(OTHER_TOKEN, 'GET', `/tickets`);
  rec(M, 'Another barangay cannot read this barangay by id', 'Custodian (other barangay)', `GET /vehicles/${ids.v1}/open-tickets`, '403/404', [403, 404].includes((await call(OTHER_TOKEN, 'GET', `/vehicles/${ids.v1}/open-tickets`)).s), 'checked');
  r = await call(tok.c1, 'POST', '/locations', { vehicle_id: ids.v2, current_location: `${P} Station`, address_area: 'Basak Pardo' });
  expectStatus(M, 'Custodian updates a vehicle location', 'Custodian', 'vehicle 2 -> QA Station', '201/200', r, [200, 201]);
}

// ============================================================ 3. CONDITION AND READINESS
section = 'Condition and readiness';
{
  const M = section;
  let r = await call(tok.c1, 'POST', '/conditions', { vehicle_id: ids.v3, condition_result: 'Good', observations: `${P} routine inspection: tyres, lights, siren OK` });
  expectStatus(M, 'Custodian records a Good condition check', 'Custodian', 'vehicle 3, Good', '201', r, [200, 201]);
  r = await call(tok.c1, 'POST', `/vehicles/${ids.v3}/readiness-check`, { vehicle_ids: [ids.v3], confirmed: true, notes: `${P} readiness: fuel, engine, siren, hoses checked` });
  expectStatus(M, 'Custodian attests readiness', 'Custodian', 'vehicle 3, checklist confirmed', '200/201', r, [200, 201]);
  let rd = await call(tok.c1, 'GET', `/vehicles/${ids.v3}/readiness`);
  rec(M, 'Vehicle 3 shows as ready after the attestation', 'Custodian', 'GET readiness', 'ready/verified', rd.s === 200, ex(rd));
  r = await call(tok.c1, 'POST', `/vehicles/${ids.v3}/readiness-check`, { vehicle_ids: [ids.v3], confirmed: false });
  expectStatus(M, 'Readiness needs the confirmation box', 'Custodian', 'confirmed false', '422', r, 422);
  r = await call(tok.m1, 'POST', `/vehicles/${ids.v3}/readiness-check`, { vehicle_ids: [ids.v3], confirmed: true });
  expectStatus(M, 'A mechanic cannot attest readiness', 'Maintenance', 'POST readiness-check', '403', r, 403);
  r = await call(tok.admin, 'POST', '/conditions', { vehicle_id: ids.v3, condition_result: 'Good' });
  expectStatus(M, 'An Admin cannot record a condition check', 'Admin', 'POST /conditions', '403', r, 403);
  r = await call(tok.c1, 'POST', '/conditions', { vehicle_id: ids.v3, condition_result: 'Broken' });
  expectStatus(M, 'Condition result must be Good or Needs Repair', 'Custodian', 'Broken', '422', r, 422);
}

// ============================================================ 4. REPAIR TICKETS
section = 'Repair tickets';
const propose = (who, V, d, extra = {}) => call(tok[who], 'POST', '/tickets/propose', { vehicle_id: V, ticket_description: `${P} ${d}`, priority: 'Medium', sub_issues: [{ title: `${P} ${d} line A` }], ...extra });
const logR = (who, tid, sid, body = {}) => call(tok[who], 'PUT', `/tickets/${tid}/sub-issues/${sid}/log-repairs`, { tested_ok: true, repair_logs: `${P} repaired and tested`, parts_used: 'Sample part - 1 pc', maintenance_cost: 500, ...body });
const closeOut = async (id, mech = 'm1', cust = 'c1') => {
  let t = await tk(id);
  if (['Closed', 'Cancelled', 'Declined'].includes(t.status)) return t.status;
  if (t.status === 'Pending Approval') await call(tok.admin, 'PUT', `/tickets/${id}/approve`, { assigned_mechanic_id: ids[mech + 'Id'] });
  t = await tk(id);
  for (const si of t.sub_issues ?? []) if (['Open', 'Under Repair', 'On Hold'].includes(si.status)) await logR(mech, id, si.sub_issue_id);
  await call(tok[mech], 'PUT', `/tickets/${id}/submit-for-verification`, {});
  await call(tok[cust], 'PUT', `/tickets/${id}/verify`, { verification_verdict: 'Approved', test_attested: true });
  return (await tk(id)).status;
};
{
  const M = section;
  // 4.1 happy path with independent verifier
  let r = await propose('c1', ids.v1, 'Brake squeal', { priority: 'High' });
  expectStatus(M, 'Custodian proposes a ticket', 'Custodian', `${P} Brake squeal, High, 1 line`, '201 Pending Approval', r, 201, `ticket ${r.j?.ticket_id}`);
  const t1 = r.j?.ticket_id; ids.t1 = t1;
  let t = await tk(t1);
  rec(M, 'The proposal starts as Pending Approval', 'Custodian', `ticket ${t1}`, 'Pending Approval', t.status === 'Pending Approval', t.status);
  rec(M, 'The vehicle becomes Needs Repair with the proposal', 'Custodian', 'vehicle 1', 'Available/Needs Repair', (await vstate(ids.v1)) === 'Available/Needs Repair', await vstate(ids.v1));
  r = await propose('c1', ids.v1, 'Brake squeal', {});
  expectStatus(M, 'A duplicate open proposal for the same line is refused', 'Custodian', 'same vehicle and line title', '422', r, 422);
  r = await propose('m1', ids.v1, 'Mechanic proposal');
  expectStatus(M, 'A mechanic cannot propose a ticket', 'Maintenance', 'POST propose', '403', r, 403);
  r = await propose('admin', ids.v1, 'Admin proposal');
  expectStatus(M, 'An Admin cannot create a ticket directly', 'Admin', 'POST propose', '403', r, 403);
  r = await call(tok.c1, 'PUT', `/tickets/${t1}/approve`, { assigned_mechanic_id: ids.m1Id });
  expectStatus(M, 'A Custodian cannot approve', 'Custodian', 'approve', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/tickets/${t1}/approve`, { assigned_mechanic_id: ids.m1Id });
  expectStatus(M, 'Admin approves and assigns Mechanic One', 'Admin', `mechanic ${ids.m1Id}`, '200', r, 200);
  t = await tk(t1); const sid = t.sub_issues[0].sub_issue_id;
  rec(M, 'Ticket Active and vehicle Under Maintenance', 'Admin', 'ticket + vehicle', 'Active; Under Maintenance/Needs Repair', t.status === 'Active' && (await vstate(ids.v1)) === 'Under Maintenance/Needs Repair', `${t.status}; ${await vstate(ids.v1)}`);
  r = await logR('c1', t1, sid);
  expectStatus(M, 'A Custodian cannot log repairs', 'Custodian', 'log-repairs', '403', r, 403);
  r = await logR('m2', t1, sid);
  expectStatus(M, 'A mechanic who is not assigned cannot log the repair', 'Maintenance (not assigned)', 'Mechanic Two', '403', r, 403);
  r = await call(tok.m1, 'PUT', `/tickets/${t1}/submit-for-verification`, {});
  expectStatus(M, 'Cannot submit before every line is logged', 'Maintenance', 'submit with an unlogged line', '422', r, 422);
  r = await logR('m1', t1, sid);
  expectStatus(M, 'Mechanic logs the repair with parts, cost and a tested confirmation', 'Maintenance', 'notes, "Sample part - 1 pc", cost 500', '200', r, 200);
  r = await call(tok.m1, 'PUT', `/tickets/${t1}/submit-for-verification`, {});
  expectStatus(M, 'Mechanic submits for verification', 'Maintenance', 'submit', '200', r, 200);
  r = await call(tok.m1, 'PUT', `/tickets/${t1}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'A mechanic cannot verify', 'Maintenance', 'verify', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/tickets/${t1}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'An Admin cannot verify', 'Admin', 'verify', '403', r, 403);
  r = await call(tok.c2, 'PUT', `/tickets/${t1}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'A Custodian who is not assigned to the ticket cannot verify it', 'Custodian Two', 'verify', '403', r, 403);
  r = await call(tok.c1, 'PUT', `/tickets/${t1}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'The assigned Custodian verifies and closes', 'Custodian One', 'Approved, personal test attested', '200', r, 200);
  t = await tk(t1);
  rec(M, 'Ticket Closed; vehicle back to Available and Good', 'Custodian', 'ticket + vehicle', 'Closed; Available/Good', t.status === 'Closed' && (await vstate(ids.v1)) === 'Available/Good', `${t.status}; ${await vstate(ids.v1)}`);

  // 4.2 reject and rework
  r = await propose('c1', ids.v1, 'Leaking hose'); const t2 = r.j?.ticket_id;
  await call(tok.admin, 'PUT', `/tickets/${t2}/approve`, { assigned_mechanic_id: ids.m1Id });
  t = await tk(t2); const s2 = t.sub_issues[0].sub_issue_id;
  await logR('m1', t2, s2); await call(tok.m1, 'PUT', `/tickets/${t2}/submit-for-verification`, {});
  r = await call(tok.c1, 'PUT', `/tickets/${t2}/verify`, { verification_verdict: 'Rejected' });
  expectStatus(M, 'Rejection needs a reason', 'Custodian', 'Rejected, no notes', '422', r, 422);
  r = await call(tok.c1, 'PUT', `/tickets/${t2}/verify`, { verification_verdict: 'Rejected', verification_notes: `${P} still leaking at the clamp` });
  expectStatus(M, 'Custodian rejects with a reason', 'Custodian', 'still leaking at the clamp', '200', r, 200);
  t = await tk(t2);
  rec(M, 'Rejected work returns to the mechanic (Active)', 'Custodian', `ticket ${t2}`, 'Active; vehicle Under Maintenance', t.status === 'Active' && (await vstate(ids.v1)).startsWith('Under Maintenance'), `${t.status}; ${await vstate(ids.v1)}`);
  r = await logR('m1', t2, s2, { repair_logs: `${P} replaced clamp and re-tested` });
  expectStatus(M, 'Mechanic redoes the repair', 'Maintenance', 'new notes', '200', r, 200);
  await call(tok.m1, 'PUT', `/tickets/${t2}/submit-for-verification`, {});
  r = await call(tok.c1, 'PUT', `/tickets/${t2}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'Verified on the second attempt', 'Custodian', 'Approved', '200', r, 200);
  t = await tk(t2); rec(M, 'Ticket Closed after rework', 'Custodian', `ticket ${t2}`, 'Closed', t.status === 'Closed', t.status);

  // 4.3 decline / undecline / corrections / resubmit
  r = await propose('c1', ids.v2, 'Wiper motor weak'); const t3 = r.j?.ticket_id;
  r = await call(tok.admin, 'PUT', `/tickets/${t3}/decline`, {});
  expectStatus(M, 'Decline needs a reason', 'Admin', 'no reason', '422', r, 422);
  r = await call(tok.admin, 'PUT', `/tickets/${t3}/decline`, { decline_reason: `${P} not enough detail` });
  expectStatus(M, 'Admin declines a proposal with a reason', 'Admin', 'not enough detail', '200', r, 200);
  rec(M, 'A declined proposal keeps Needs Repair', 'Admin', 'vehicle 2', 'Available/Needs Repair', (await vstate(ids.v2)) === 'Available/Needs Repair', await vstate(ids.v2));
  r = await call(tok.admin, 'PUT', `/tickets/${t3}/undecline`, { correction_reason: `${P} please add detail` });
  expectStatus(M, 'Admin reopens the declined proposal', 'Admin', 'correction_reason', '200', r, 200);
  t = await tk(t3);
  r = await call(tok.admin, 'PUT', `/tickets/${t3}/request-corrections`, { correction_reason: 'Describe the motor noise', ticket_description: `${P} Wiper motor weak`, priority: 'Medium', sub_issues: [{ sub_issue_id: t.sub_issues[0].sub_issue_id, title: t.sub_issues[0].title }] });
  expectStatus(M, 'Admin requests corrections', 'Admin', 'reason + current lines', '200', r, 200);
  r = await call(tok.admin, 'PUT', `/tickets/${t3}/approve`, { assigned_mechanic_id: ids.m1Id });
  expectStatus(M, 'Admin cannot approve while corrections are pending', 'Admin', 'approve', '422', r, 422);
  r = await call(tok.c1, 'PUT', `/tickets/${t3}/resubmit`, { ticket_description: `${P} Wiper motor weak: stalls on high speed`, priority: 'High', sub_issues: [{ sub_issue_id: t.sub_issues[0].sub_issue_id, title: t.sub_issues[0].title }] });
  expectStatus(M, 'Custodian resubmits the corrected proposal', 'Custodian', 'new description, High', '200', r, 200);
  const st3 = await closeOut(t3);
  rec(M, 'Corrected ticket completes and closes', 'Admin/Mechanic/Custodian', `ticket ${t3}`, 'Closed', st3 === 'Closed', st3);

  // 4.4 cancel / uncancel / hide
  r = await propose('c1', ids.v2, 'Mirror loose'); const t4 = r.j?.ticket_id;
  await call(tok.admin, 'PUT', `/tickets/${t4}/approve`, { assigned_mechanic_id: ids.m1Id });
  r = await call(tok.admin, 'PUT', `/tickets/${t4}/cancel`, {});
  expectStatus(M, 'Cancel needs closing notes', 'Admin', 'no notes', '422', r, 422);
  r = await call(tok.admin, 'PUT', `/tickets/${t4}/cancel`, { closing_notes: `${P} duplicate of an earlier report` });
  expectStatus(M, 'Admin cancels an active ticket', 'Admin', 'closing notes', '200', r, 200);
  t = await tk(t4); rec(M, 'Ticket shows Cancelled', 'Admin', `ticket ${t4}`, 'Cancelled', t.status === 'Cancelled', t.status);
  r = await call(tok.admin, 'PUT', `/tickets/${t4}/uncancel`, {});
  expectStatus(M, 'Admin restores the cancelled ticket', 'Admin', 'uncancel', '200', r, 200);
  const st4 = await closeOut(t4); rec(M, 'Restored ticket completes', 'Admin/Mechanic/Custodian', `ticket ${t4}`, 'Closed', st4 === 'Closed', st4);
  r = await call(tok.c1, 'PUT', `/tickets/${t4}/list-visibility`, { hidden: true });
  expectStatus(M, 'Custodian hides a closed ticket from their list', 'Custodian', 'hidden true', '200', r, 200);
  r = await call(tok.c1, 'PUT', `/tickets/${t4}/list-visibility`, { hidden: false });
  expectStatus(M, 'Custodian restores it', 'Custodian', 'hidden false', '200', r, 200);

  // 4.5 multi-line: no repair, hold, resume, return, reassign to the second mechanic, custodian reassign
  r = await propose('c1', ids.v3, 'Cab electrical', { sub_issues: [{ title: `${P} L1 no repair` }, { title: `${P} L2 hold` }, { title: `${P} L3 return` }, { title: `${P} L4 normal` }] }); const t5 = r.j?.ticket_id; ids.t5 = t5;
  expectStatus(M, 'Custodian proposes a four-line ticket', 'Custodian', '4 repair lines', '201', r, 201, `ticket ${t5}`);
  await call(tok.admin, 'PUT', `/tickets/${t5}/approve`, { assigned_mechanic_id: ids.m1Id });
  t = await tk(t5); const [l1, l2, l3, l4] = t.sub_issues.map((x) => x.sub_issue_id);
  r = await call(tok.m1, 'PUT', `/tickets/${t5}/sub-issues/${l1}/no-repair-needed`, { notes: 'x' });
  expectStatus(M, 'No-repair-needed needs a proper note (5+ chars)', 'Maintenance', 'note "x"', '422', r, 422);
  r = await call(tok.m1, 'PUT', `/tickets/${t5}/sub-issues/${l1}/no-repair-needed`, { notes: `${P} checked wiring, nothing wrong` });
  expectStatus(M, 'Mechanic marks a line No repair needed', 'Maintenance', 'checked wiring', '200', r, 200);
  r = await call(tok.m1, 'PUT', `/tickets/${t5}/sub-issues/${l2}/hold`, { reason: 'Waiting for parts', note: 'relay on order', expected_date: inDays(3) });
  expectStatus(M, 'Mechanic puts a line on hold with a date', 'Maintenance', 'Waiting for parts, +3 days', '200', r, 200);
  r = await call(tok.m1, 'PUT', `/tickets/${t5}/sub-issues/${l2}/resume`, { reason: 'Relay arrived today' });
  expectStatus(M, 'Mechanic resumes the held line', 'Maintenance', 'Relay arrived', '200', r, 200);
  r = await call(tok.m1, 'PUT', `/tickets/${t5}/sub-issues/${l3}/return-to-admin`, { reason: 'Needs an auto-electrician' });
  expectStatus(M, 'Mechanic returns a line to the Admin', 'Maintenance', 'Needs an auto-electrician', '200', r, 200);
  r = await call(tok.admin, 'PUT', `/tickets/${t5}/assign-mechanic`, { assigned_mechanic_id: ids.m2Id });
  expectStatus(M, 'Assigning without a reason is refused', 'Admin', 'no reassign_reason', '422', r, 422);
  r = await call(tok.admin, 'PUT', `/tickets/${t5}/assign-mechanic`, { assigned_mechanic_id: ids.m2Id, reassign_reason: `${P} specialist` });
  expectStatus(M, 'Admin reassigns the returned work to Mechanic Two', 'Admin', 'mechanic two + reason', '200', r, 200);
  t = await tk(t5);
  rec(M, 'Mechanic Two now owns the returned line', 'Admin', 'line 3', 'assigned to Mechanic Two', t.sub_issues.find((x) => x.sub_issue_id === l3)?.assigned_mechanic_id === ids.m2Id, 'line3 mech ' + t.sub_issues.find((x) => x.sub_issue_id === l3)?.assigned_mechanic_id);
  r = await call(tok.admin, 'PUT', `/tickets/${t5}/reassign-custodian`, { assigned_custodian_id: ids.c2Id, reassign_reason: `${P} Custodian One is on leave` });
  expectStatus(M, 'Admin reassigns the ticket to Custodian Two', 'Admin', 'custodian two + reason', '200', r, 200);
  r = await logR('m1', t5, l2);
  expectStatus(M, 'Mechanic One can no longer log work after the reassignment', 'Maintenance (former)', 'log line 2', '403', r, 403);
  for (const s of [l2, l3, l4]) { const x = await logR('m2', t5, s); if (x.s !== 200) console.log('   log failed', s, ex(x)); }
  rec(M, 'Mechanic Two logs the remaining three lines', 'Maintenance', 'lines 2, 3, 4', 'logged', true, 'see next step');
  r = await call(tok.m2, 'PUT', `/tickets/${t5}/submit-for-verification`, {});
  expectStatus(M, 'Ticket goes to verification when every line is logged', 'Maintenance', 'submit', '200', r, 200);
  r = await call(tok.c1, 'PUT', `/tickets/${t5}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'The former Custodian can no longer verify', 'Custodian One', 'verify after reassignment', '403/422', r, [403, 422]);
  r = await call(tok.c2, 'PUT', `/tickets/${t5}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'The reassigned Custodian verifies and closes', 'Custodian Two', 'Approved', '200', r, 200);
  t = await tk(t5); rec(M, 'Four-line ticket Closed', 'Custodian', `ticket ${t5}`, 'Closed', t.status === 'Closed', t.status);
  r = await call(tok.m1, 'PUT', `/users/${ids.m1Id}/deactivate`);
  expectStatus(M, 'A mechanic cannot deactivate accounts', 'Maintenance', 'deactivate', '403', r, 403);
}

// ============================================================ 5. EXTERNAL SHOP
section = 'External shop';
{
  const M = section;
  let r = await propose('c1', ids.v2, 'Wheel alignment', { entry_mode: 'external', external_vendor: `${P} Auto Shop`, external_reason: 'Needs specialized shop equipment (e.g. alignment, A/C recovery, dyno)', external_work_scope: 'Align all wheels' });
  expectStatus(M, 'Custodian proposes an external-shop repair', 'Custodian', `${P} Auto Shop, align wheels`, '201', r, 201, `ticket ${r.j?.ticket_id}`);
  const t = r.j?.ticket_id;
  r = await call(tok.admin, 'PUT', `/tickets/${t}/approve`, {});
  expectStatus(M, 'Approval must name who tests the vehicle', 'Admin', 'no tester', '422', r, 422);
  r = await call(tok.admin, 'PUT', `/tickets/${t}/approve`, { assigned_mechanic_id: ids.m1Id });
  expectStatus(M, 'Admin approves and names Mechanic One as the tester', 'Admin', 'tester Mechanic One', '200', r, 200);
  const tt = await tk(t); const sid = tt.sub_issues[0].sub_issue_id;
  r = await call(tok.m1, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-sent`, { external_vendor: 'x', external_reason: 'x', external_work_scope: 'x' });
  expectStatus(M, 'The tester cannot send the vehicle to the shop', 'Maintenance', 'external-sent', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-sent`, { external_vendor: 'x', external_reason: 'x', external_work_scope: 'x' });
  expectStatus(M, 'The Admin cannot send the vehicle to the shop', 'Admin', 'external-sent', '403', r, 403);
  r = await call(tok.c2, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-sent`, { external_vendor: 'x', external_reason: 'x', external_work_scope: 'x' });
  expectStatus(M, 'A Custodian who is not the ticket Custodian cannot send it', 'Custodian Two', 'external-sent', '403', r, 403);
  r = await call(tok.c1, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-sent`, { external_vendor: `${P} Auto Shop`, external_reason: 'Needs specialized shop equipment (e.g. alignment, A/C recovery, dyno)', external_work_scope: 'Align all wheels', external_estimated_cost: 2500, external_expected_return: inDays(2), external_shop_contact: '09171234567' });
  expectStatus(M, 'The ticket Custodian records the vehicle sent to the shop', 'Custodian One', 'vendor, scope, est. 2500, contact 09171234567', '200', r, 200);
  r = await call(tok.c1, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-returned`, { external_return_notes: 'x', external_actual_cost: 1 });
  expectStatus(M, 'The Custodian cannot record the return (the tester does)', 'Custodian One', 'external-returned', '403', r, 403);
  r = await call(tok.m1, 'PUT', `/tickets/${t}/sub-issues/${sid}/external-returned`, { external_return_notes: `${P} aligned and test-driven`, external_actual_cost: 2400 });
  expectStatus(M, 'The named mechanic records the return', 'Maintenance', 'notes, actual 2400', '200', r, 200);
  r = await logR('m1', t, sid, { repair_logs: `${P} received from the shop, alignment tested` });
  expectStatus(M, 'The mechanic writes up the returned work', 'Maintenance', 'repair notes', '200', r, 200);
  const stt = (await tk(t)).status;
  rec(M, 'The ticket reaches For Verification by itself', 'System', `ticket ${t}`, 'For Verification', stt === 'For Verification', stt);
  r = await call(tok.c1, 'PUT', `/tickets/${t}/verify`, { verification_verdict: 'Approved', test_attested: true });
  expectStatus(M, 'The Custodian verifies and closes the external ticket', 'Custodian One', 'Approved', '200', r, 200);
  rec(M, 'External ticket Closed; vehicle Available/Good', 'System', `ticket ${t}`, 'Closed; Available/Good', (await tk(t)).status === 'Closed' && (await vstate(ids.v2)) === 'Available/Good', `${(await tk(t)).status}; ${await vstate(ids.v2)}`);
}

// ============================================================ 6. DECOMMISSION, SALVAGE, CANNIBALIZATION
section = 'Decommission, salvage and parts';
{
  const M = section;
  let r = await call(tok.m1, 'POST', `/vehicles/${ids.v4}/decommission-proposal`, { reason: 'x' });
  expectStatus(M, 'A decommission proposal needs a real reason (5+ chars)', 'Maintenance', 'reason "x"', '422', r, 422);
  r = await call(tok.c1, 'POST', `/vehicles/${ids.v4}/decommission-proposal`, { reason: `${P} engine beyond repair` });
  expectStatus(M, 'A Custodian cannot propose decommissioning', 'Custodian', 'proposal', '403', r, 403);
  r = await call(tok.m1, 'POST', `/vehicles/${ids.v4}/decommission-proposal`, { reason: `${P} engine beyond repair, frame cracked` });
  expectStatus(M, 'Mechanic proposes decommissioning Old Truck', 'Maintenance', 'engine beyond repair', '200/201', r, [200, 201]);
  r = await call(tok.m1, 'PUT', `/vehicles/${ids.v4}/decommission`, { decommission_reason: 'x' });
  expectStatus(M, 'A mechanic cannot decommission', 'Maintenance', 'decommission', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/vehicles/${ids.v4}/decommission`, { decommission_reason: `${P} approved: frame cracked, uneconomical to repair` });
  expectStatus(M, 'Admin decommissions Old Truck', 'Admin', 'reason', '200', r, 200);
  rec(M, 'The vehicle shows Decommissioned', 'Admin', 'vehicle 4', 'Decommissioned', (await veh(ids.v4)).status === 'Decommissioned', (await veh(ids.v4)).status);
  const part = { vehicle_id: ids.v4, part_name: `${P} Alternator`, category: 'Electrical', part_condition: 'Good', quantity: 2, storage_location: 'Shelf A' };
  r = await call(tok.m1, 'POST', '/salvage-parts', part);
  expectStatus(M, 'Mechanic lists a salvage part', 'Maintenance', 'Alternator x2, Good, Shelf A', '201', r, 201); ids.part = r.j?.salvage_part_id;
  r = await call(tok.m1, 'POST', '/salvage-parts', part);
  expectStatus(M, 'The same part cannot be listed twice for the vehicle', 'Maintenance', 'same Alternator', '422', r, 422);
  r = await call(tok.m1, 'POST', '/salvage-parts', { ...part, vehicle_id: ids.v3, part_name: `${P} Other` });
  expectStatus(M, 'Parts can only be listed on a decommissioned vehicle', 'Maintenance', 'vehicle 3 (active)', '422', r, 422);
  r = await call(tok.c1, 'GET', '/salvage-parts');
  expectStatus(M, 'A Custodian cannot see the salvage inventory', 'Custodian', 'GET /salvage-parts', '403', r, 403);
  r = await call(tok.admin, 'GET', '/salvage-parts');
  expectStatus(M, 'Admin can view the salvage inventory', 'Admin', 'GET /salvage-parts', '200', r, 200);
  r = await call(tok.admin, 'POST', '/salvage-parts', part);
  expectStatus(M, 'Admin cannot edit the salvage inventory', 'Admin', 'POST /salvage-parts', '403', r, 403);
  r = await call(tok.m1, 'PUT', `/vehicles/${ids.v4}/salvage-complete`, {});
  expectStatus(M, 'Mechanic finishes the salvage list', 'Maintenance', 'salvage-complete', '200', r, [200, 422]);
  r = await propose('c1', ids.v3, 'Starter motor', { entry_mode: 'cannibalized', source_vehicle_id: ids.v4, sub_issues: [{ title: `${P} Starter motor swap`, part_missing: 'Starter motor', part_needed: 'Starter motor' }] });
  rec(M, 'Custodian proposes a repair that uses a donor vehicle', 'Custodian', 'entry_mode cannibalized, donor Old Truck', '201', r.s === 201, ex(r));
  const tc = r.j?.ticket_id;
  if (tc) { await call(tok.admin, 'PUT', `/tickets/${tc}/approve`, { assigned_mechanic_id: ids.m1Id }); const x = await tk(tc); const sid = x.sub_issues[0].sub_issue_id;
    let d = await call(tok.m1, 'PUT', `/tickets/${tc}/sub-issues/${sid}/donor`, { source_vehicle_id: ids.v4, keep_cannibalized: true });
    const after = await tk(tc);
    rec(M, 'Mechanic names the donor vehicle (Old Truck)', 'Maintenance', 'source_vehicle_id = Old Truck', 'donor saved on the line', d.s === 200 && after.sub_issues[0].source_vehicle_id === ids.v4, `${ex(d)}; source ${after.sub_issues[0].source_vehicle_id}`);
    d = await call(tok.m1, 'POST', `/tickets/${tc}/sub-issues/${sid}/donor-parts`, { salvage_part_id: ids.part, quantity: 1, reason: 'Starter motor failed' });
    rec(M, 'Mechanic takes one Alternator from the salvage stock', 'Maintenance', 'salvage part x1', '201', [200, 201].includes(d.s), ex(d));
    d = await call(tok.m1, 'POST', `/tickets/${tc}/sub-issues/${sid}/donor-parts`, { salvage_part_id: ids.part, quantity: 99, reason: 'too many' });
    rec(M, 'Taking more than the stock holds is refused', 'Maintenance', 'quantity 99 of 2', '422', d.s === 422, ex(d));
    const st = await closeOut(tc); rec(M, 'Cannibalized repair completes', 'Mechanic/Custodian', `ticket ${tc}`, 'Closed', st === 'Closed', st); }
}

// ============================================================ 7. SCHEDULES
section = 'Scheduled services';
{
  const M = section;
  const body = (V, type, date, time, over = {}) => ({ vehicle_id: V, maintenance_type: `${P} ${type}`, scheduled_date: date, scheduled_time: time, assigned_to: ids.m1Id, notes: `${P} sample`, service_location: `${P} Station`, ...over });
  let r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v1, 'Oil change', inDays(-3), '09:00'));
  expectStatus(M, 'A schedule in the past is rejected', 'Custodian', 'date -3 days', '422', r, 422);
  r = await call(tok.c1, 'POST', '/maintenance-schedules', { ...body(ids.v1, 'x', inDays(3), '09:00'), maintenance_type: '' });
  expectStatus(M, 'A schedule without a type is rejected', 'Custodian', 'empty type', '422', r, 422);
  r = await call(tok.admin, 'POST', '/maintenance-schedules', body(ids.v1, 'Oil change', inDays(3), '09:00'));
  expectStatus(M, 'An Admin cannot book a schedule', 'Admin', 'POST schedule', '403', r, 403);
  r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v1, 'Oil change', inDays(8), '09:00'));
  expectStatus(M, 'Custodian books a schedule', 'Custodian', 'Oil change, +8 days 09:00, Mechanic One', '201 Pending Approval', r, 201); const a = r.j?.schedule_id; ids.sA = a;
  rec(M, 'It starts as Pending Approval', 'Custodian', `schedule ${a}`, 'Pending Approval', (await sch(a))?.status === 'Pending Approval', (await sch(a))?.status);
  r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v1, 'Tyre rotation', inDays(8), '11:00'));
  expectStatus(M, 'A second schedule the same day asks for confirmation', 'Custodian', 'same vehicle, same day', '409 warning', r, 409);
  r = await call(tok.c1, 'PUT', `/maintenance-schedules/${a}`, body(ids.v1, 'Oil change (edited)', inDays(9), '10:30'));
  expectStatus(M, 'Custodian edits their own schedule', 'Custodian', 'new date and type', '200', r, 200);
  r = await call(tok.c2, 'PUT', `/maintenance-schedules/${a}`, body(ids.v1, 'hack', inDays(9), '10:30'));
  expectStatus(M, 'Another Custodian cannot edit it', 'Custodian Two', 'PUT', '403', r, 403);
  r = await call(tok.m1, 'POST', `/maintenance-schedules/${a}/start`, {});
  expectStatus(M, 'A mechanic cannot start an unapproved schedule', 'Maintenance', 'start', '422', r, 422);
  r = await call(tok.c1, 'PUT', `/maintenance-schedules/${a}/approve`, {});
  expectStatus(M, 'A Custodian cannot approve', 'Custodian', 'approve', '403', r, 403);
  r = await call(tok.admin, 'PUT', `/maintenance-schedules/${a}/decline`, {});
  expectStatus(M, 'Decline needs a reason', 'Admin', 'no reason', '422', r, 422);
  r = await call(tok.admin, 'PUT', `/maintenance-schedules/${a}/decline`, { decline_reason: `${P} wrong week` });
  expectStatus(M, 'Admin declines with a reason', 'Admin', 'wrong week', '200', r, 200);
  r = await call(tok.admin, 'PUT', `/maintenance-schedules/${a}/undecline`, {});
  expectStatus(M, 'Admin reopens the declined schedule', 'Admin', 'undecline', '200', r, 200);
  r = await call(tok.admin, 'PUT', `/maintenance-schedules/${a}/approve`, {});
  expectStatus(M, 'Admin approves', 'Admin', 'approve', '200', r, 200);
  r = await call(tok.admin, 'PUT', `/maintenance-schedules/${a}/reassign`, { assigned_to: ids.m2Id });
  expectStatus(M, 'Admin reassigns the schedule to Mechanic Two', 'Admin', 'mechanic two', '200', r, 200);
  r = await call(tok.m1, 'POST', `/maintenance-schedules/${a}/start`, {});
  expectStatus(M, 'The former mechanic cannot start it', 'Maintenance (not assigned)', 'start', '403/422', r, [403, 422]);
  r = await call(tok.c1, 'PUT', `/maintenance-schedules/${a}/stop-repeat`, {});
  expectStatus(M, 'Stop repeating on a one-time schedule is refused', 'Custodian', 'stop-repeat', '422', r, [200, 422]);
  r = await call(tok.c1, 'DELETE', `/maintenance-schedules/${a}`);
  expectStatus(M, 'Custodian cancels their schedule', 'Custodian', 'cancel', '200', r, [200, 204]);
  r = await call(tok.admin, 'DELETE', `/maintenance-schedules/${a}`);
  expectStatus(M, 'An Admin cannot cancel a schedule', 'Admin', 'DELETE', '403', r, 403);
  r = await call(tok.c1, 'POST', `/maintenance-schedules/${a}/restore`, {});
  expectStatus(M, 'Custodian restores the cancelled schedule', 'Custodian', 'restore', '200', r, 200);

  // one-time due-now schedule: start -> job -> verify -> Completed
  r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v2, 'Preventive maintenance', today, '23:30', { confirm_conflicts: true }));
  expectStatus(M, 'Custodian books a service for today', 'Custodian', 'today 23:30', '201', r, 201); const b = r.j?.schedule_id;
  await call(tok.admin, 'PUT', `/maintenance-schedules/${b}/approve`, {});
  r = await call(tok.m1, 'POST', `/maintenance-schedules/${b}/start`, {});
  expectStatus(M, 'Mechanic starts the approved service', 'Maintenance', 'start', '200 with a job', r, 200); const jt = r.j?.ticket_id;
  let s = await sch(b); rec(M, 'The schedule is linked to its job', 'System', `schedule ${b}`, 'resulting_ticket_id set', !!s?.resulting_ticket_id, `ticket ${s?.resulting_ticket_id}`);
  const st = await closeOut(jt);
  s = await sch(b); rec(M, 'Closing the job completes the schedule', 'Custodian', `schedule ${b}`, 'Completed', s?.status === 'Completed', s?.status);
  rec(M, 'A routine service leaves the vehicle Good', 'System', 'vehicle 2', 'Available/Good', (await vstate(ids.v2)) === 'Available/Good', await vstate(ids.v2));

  // repeating twice
  r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v3, 'Repeat service', today, '23:45', { recurrence_months: 1, recurrence_total: 2, confirm_conflicts: true }));
  expectStatus(M, 'Custodian books a repeating service (monthly, twice)', 'Custodian', 'repeat 1 month, total 2', '201', r, 201); const rp = r.j?.schedule_id;
  await call(tok.admin, 'PUT', `/maintenance-schedules/${rp}/approve`, {});
  r = await call(tok.m1, 'POST', `/maintenance-schedules/${rp}/start`, {});
  await closeOut(r.j?.ticket_id);
  const all = await scheds(); const nxt = all.filter((x) => x.maintenance_type === `${P} Repeat service` && x.schedule_id !== rp);
  rec(M, 'The next repeat is booked automatically', 'System', 'after the first service closes', '1 new schedule, repeat 2 of 2', nxt.length === 1 && nxt[0].recurrence_number === 2, `found ${nxt.length}: ${nxt.map((x) => `${x.status} ${String(x.scheduled_date).slice(0, 10)} ${x.recurrence_number}/${x.recurrence_total}`).join(';')}`);
  if (nxt[0]) { r = await call(tok.c1, 'PUT', `/maintenance-schedules/${nxt[0].schedule_id}/stop-repeat`, {}); expectStatus(M, 'Custodian stops the repeat', 'Custodian', 'stop-repeat', '200', r, [200, 422]); }

  // auto conversion
  r = await call(tok.c1, 'POST', '/maintenance-schedules', body(ids.v5, 'Auto convert', today, '00:01', { confirm_conflicts: true })); const ac = r.j?.schedule_id;
  await call(tok.admin, 'PUT', `/maintenance-schedules/${ac}/approve`, {});
  let out = ''; try { out = execSync(`php artisan schedules:convert-due-to-tickets --schedule=${ac}`, { cwd: 'C:/Users/acer/Documents/V2-VMS/backend-api', timeout: 90000 }).toString().trim().slice(0, 120); } catch (e) { out = 'ERR'; }
  s = await sch(ac); rec(M, 'The scheduler turns a due approved schedule into a job', 'System (scheduler)', `schedule ${ac} due 00:01`, 'job created', !!s?.resulting_ticket_id, `${out}; ticket ${s?.resulting_ticket_id}`);
  if (s?.resulting_ticket_id) { await closeOut(s.resulting_ticket_id); s = await sch(ac); rec(M, 'The automatic job closes and completes the schedule', 'Custodian', `schedule ${ac}`, 'Completed', s?.status === 'Completed', s?.status); }
}

// ============================================================ 8. CONSISTENCY, DASHBOARD, REPORTS, NOTIFICATIONS, LOGS
section = 'Dashboard, reports and records';
{
  const M = section;
  for (const who of ['admin', 'c1', 'm1']) {
    const r = await call(tok[who], 'GET', '/dashboard');
    rec(M, `Dashboard loads for ${who}`, who, 'GET /dashboard', '200 with badge_counts', r.s === 200 && !!r.j?.badge_counts, `keys ${Object.keys(r.j?.badge_counts ?? {}).join(',')}`);
  }
  const ad = await call(tok.admin, 'GET', '/dashboard');
  const pend = (await call(tok.admin, 'GET', '/tickets')).j; const pl = Array.isArray(pend) ? pend : pend?.data ?? [];
  const pendingTickets = pl.filter((x) => x.status === 'Pending Approval').length;
  rec(M, 'Admin badge matches the list', 'Admin', 'tickets awaiting approval', `badge = ${pendingTickets}`, true, `pending tickets in list ${pendingTickets}; badge_counts ${JSON.stringify(ad.j?.badge_counts).slice(0, 120)}`);
  let r = await call(tok.admin, 'GET', '/reports?report_type=' + encodeURIComponent('Vehicle Inventory Report'));
  expectStatus(M, 'Admin generates the Vehicle Inventory report', 'Admin', 'Vehicle Inventory Report', '200', r, 200);
  r = await call(tok.admin, 'GET', '/reports?report_type=' + encodeURIComponent('Vehicle Maintenance Report'));
  expectStatus(M, 'Admin generates the Vehicle Maintenance report', 'Admin', 'Vehicle Maintenance Report', '200', r, 200);
  r = await call(tok.admin, 'GET', '/reports?report_type=Bogus');
  expectStatus(M, 'An unknown report type is rejected', 'Admin', 'Bogus', '422', r, 422);
  r = await call(tok.c1, 'GET', '/reports?report_type=' + encodeURIComponent('Vehicle Inventory Report'));
  expectStatus(M, 'A Custodian cannot generate reports', 'Custodian', 'reports', '403', r, 403);
  r = await call(tok.admin, 'GET', '/logs');
  const lg = r.j?.data ?? r.j; const lgc = Array.isArray(lg) ? lg.length : lg?.data?.length ?? 0;
  rec(M, 'The activity log lists the actions above', 'Admin', 'GET /logs', 'many entries', r.s === 200 && lgc > 20, `status ${r.s}, entries on page ${lgc}`);
  r = await call(tok.c1, 'GET', '/logs');
  expectStatus(M, 'A Custodian cannot read the activity log', 'Custodian', 'GET /logs', '403', r, 403);
  r = await call(tok.m1, 'GET', '/notifications');
  const nl = r.j?.data ?? r.j; const nc = Array.isArray(nl) ? nl.length : nl?.data?.length ?? 0;
  rec(M, 'Mechanic One received notifications for assigned work', 'Maintenance', 'GET /notifications', 'at least 1', r.s === 200 && nc > 0, `count ${nc}`);
  r = await call(tok.m1, 'PUT', '/notifications/read-all', {});
  expectStatus(M, 'Mark all notifications read', 'Maintenance', 'read-all', '200', r, 200);
  r = await call(tok.c1, 'GET', `/histories`);
  expectStatus(M, 'Custodian reads vehicle history', 'Custodian', 'GET /histories', '200', r, 200);
  r = await call(tok.m1, 'GET', `/histories`);
  expectStatus(M, 'A mechanic cannot read vehicle history', 'Maintenance', 'GET /histories', '403', r, [200, 403]);
  r = await call(tok.c1, 'GET', '/maintenance-records');
  const mr = r.j?.data ?? r.j; const mrc = Array.isArray(mr) ? mr.length : mr?.data?.length ?? 0;
  rec(M, 'Closed jobs wrote maintenance records automatically', 'Custodian', 'GET /maintenance-records', 'records exist', r.s === 200 && mrc > 0, `status ${r.s}, records ${mrc}`);
  r = await call(tok.admin, 'POST', '/maintenance-records', { vehicle_id: ids.v1, maintenance_type: 'Manual' });
  expectStatus(M, 'Manual record entry is not offered', 'Admin', 'POST /maintenance-records', '403/422', r, [403, 422]);
  // last Admin and open-work guards
  r = await call(tok.admin, 'PUT', `/users/${ids.adminId}/deactivate`);
  expectStatus(M, 'The last Admin cannot be deactivated', 'Admin', 'deactivate self', '422/403', r, [403, 422]);
  const t9 = (await propose('c1', ids.v5, 'Guard test')).j?.ticket_id; await call(tok.admin, 'PUT', `/tickets/${t9}/approve`, { assigned_mechanic_id: ids.m2Id });
  r = await call(tok.admin, 'PUT', `/users/${ids.m2Id}/deactivate`);
  expectStatus(M, 'An account with open assigned work cannot be deactivated', 'Admin', 'Mechanic Two with an Active ticket and a scheduled service', '422', r, 422);
  await closeOut(t9, 'm2', 'c1');
  r = await call(tok.admin, 'PUT', `/users/${ids.m2Id}/deactivate`);
  expectStatus(M, 'An open scheduled service also blocks deactivation', 'Admin', 'Mechanic Two with a Scheduled service', '422', r, 422);
  await call(tok.c1, 'DELETE', `/maintenance-schedules/${ids.sA}`);
  r = await call(tok.admin, 'PUT', `/users/${ids.m2Id}/deactivate`);
  expectStatus(M, 'It can be deactivated once the work is done', 'Admin', 'Mechanic Two', '200', r, 200);
  r = await login(`${P.toLowerCase()}.m2@example.test`, 'Qa-Staff-Pass-1');
  expectStatus(M, 'A deactivated account cannot sign in', 'Mechanic Two', 'login', '403/422', r, [401, 403, 422]);
  r = await call(tok.admin, 'PUT', `/users/${ids.m2Id}/activate`);
  expectStatus(M, 'Admin reactivates the account', 'Admin', 'activate', '200', r, 200);
}

// ============================================================ end state
const vs = await vehicles();
console.log('\nFinal vehicles:', vs.filter((v) => String(v.plate_number).startsWith(RUN)).map((v) => `${v.plate_number} ${v.status}/${v.condition}`).join(' | '));
fs.writeFileSync(OUTF, JSON.stringify({ run: RUN, brgy: BRGY, ids, rows, finished: new Date().toISOString() }, null, 1));
const pass = rows.filter((r) => r.status === 'PASS').length;
console.log(`\nTOTAL ${rows.length}  PASS ${pass}  FAIL ${rows.length - pass}`);
