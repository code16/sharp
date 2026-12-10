import { __ } from "@/utils/i18n";

export function validateTextField(value, { maxlength }) {
    // count characters as the server will store them, normalized
    if(maxlength && value?.normalize().length > maxlength) {
        return __('sharp::form.text.validation.maxlength', { maxlength });
    }
    return null;
}
