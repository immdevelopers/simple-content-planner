// HTML forms can leave legacy JSON values as "0"/"1"; Boolean("0") is true.
export function plannerPlatforms(values = {}) {
    const enabled = value => [true, 1, '1'].includes(value);
    return {instagram: enabled(values?.instagram), tiktok: enabled(values?.tiktok)};
}
