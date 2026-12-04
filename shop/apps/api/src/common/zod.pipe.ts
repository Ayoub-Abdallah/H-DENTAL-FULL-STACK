import { BadRequestException, PipeTransform } from '@nestjs/common';
import type { ZodType } from 'zod';

/** Validates and coerces a request body / query with a zod schema. */
export class ZodPipe<T> implements PipeTransform {
  constructor(private readonly schema: ZodType<T>) {}

  transform(value: unknown): T {
    const result = this.schema.safeParse(value ?? {});
    if (!result.success) {
      const fields: Record<string, string> = {};
      for (const issue of result.error.issues) fields[issue.path.join('.') || '_'] = issue.message;
      throw new BadRequestException({ code: 'VALIDATION_ERROR', message: 'Invalid data', fields });
    }
    return result.data;
  }
}
