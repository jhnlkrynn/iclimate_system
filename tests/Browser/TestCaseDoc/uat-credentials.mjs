export const UAT_ACCOUNTS = {
    farmer: {
        email: process.env.UAT_FARMER_EMAIL || '',
        password: process.env.UAT_FARMER_PASSWORD || '',
    },
    mao: {
        email: process.env.UAT_MAO_EMAIL || '',
        password: process.env.UAT_MAO_PASSWORD || '',
    },
    maoHead: {
        email: process.env.UAT_MAO_HEAD_EMAIL || '',
        password: process.env.UAT_MAO_HEAD_PASSWORD || '',
    },
    chairman: {
        email: process.env.UAT_CHAIRMAN_EMAIL || '',
        password: process.env.UAT_CHAIRMAN_PASSWORD || '',
    },
};

export function requireAccount(role) {
    const acct = UAT_ACCOUNTS[role];
    if (!acct || !acct.email || !acct.password) {
        throw new Error(`Missing UAT credentials in env for role "${role}". Set UAT_${role.replace(/[A-Z]/g, (m) => '_' + m).toUpperCase()}_EMAIL and _PASSWORD.`);
    }
    return acct;
}
